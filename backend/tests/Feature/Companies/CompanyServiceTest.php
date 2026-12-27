<?php

namespace Tests\Feature\Companies;

use App\Domain\Companies\GetCompanyResponse;
use App\Domain\Companies\RegisterCompanyRequest;
use App\Domain\Companies\RegisterCompanyResponse;
use App\Domain\Companies\SearchCompaniesRequest;
use App\Domain\Companies\SearchCompaniesResponse;
use App\Models\Company;
use App\Models\User;
use App\Services\Companies\CompanyService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompanyServiceTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_service_registers_replays_and_reads_without_an_http_session(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);
        $service = app(CompanyService::class);
        $requestKey = (string) Str::uuid();
        $payload = $this->payload();
        $payload['legal_name'] = '  '.$payload['legal_name'].'  ';
        $request = RegisterCompanyRequest::fromPayload($payload, $actor, $requestKey);
        $this->assertSame(trim($payload['legal_name']), $request->getLegalName());
        $this->assertNull($request->getTradeName());
        $this->assertEqualsCanonicalizing(array_keys($request->rules()), array_keys($request->companyFields()));
        $result = $service->registerCompany($actor, $request, $requestKey, (string) Str::uuid());

        $this->assertInstanceOf(RegisterCompanyResponse::class, $result);
        $retry = $service->registerCompany($actor, RegisterCompanyRequest::fromPayload($this->payload(), $actor, $requestKey), $requestKey, (string) Str::uuid());
        $this->assertSame($result->snapshot(), $retry->snapshot());
        $company = $service->getCompany($actor, $result->getData()->getId(), (string) Str::uuid());
        $filters = SearchCompaniesRequest::fromFilters([], $actor);
        $this->assertSame(1, $filters->getPage());
        $this->assertSame(20, $filters->getPerPage());
        $this->assertNull($filters->getQ());
        $page = $service->searchCompanies($actor, $filters, (string) Str::uuid());

        $this->assertInstanceOf(GetCompanyResponse::class, $company);
        $this->assertInstanceOf(SearchCompaniesResponse::class, $page);
        $this->assertSame($company->getData()->getId(), $result->getData()->getId());
        $this->assertSame('PENDING', $result->getData()->getStatus());
        $this->assertSame([], $result->getWarnings());
        $this->assertCount(1, $page->getData());
        $this->assertSame($company->getData()->getId(), $page->getData()[0]->getId());
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('api_requests', 1);
        $this->assertDatabaseCount('audit_events', 3);
        $this->assertGuest('web');
    }

    public function test_service_pagination_uses_explicit_filters_and_audits_only_returned_companies(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);
        Company::factory()->create(['legal_name' => 'Alpha', 'status' => 'PENDING', 'created_by' => $actor->id]);
        $beta = Company::factory()->create(['legal_name' => 'Beta', 'status' => 'PENDING', 'created_by' => $actor->id]);
        Company::factory()->create(['legal_name' => 'Gamma', 'status' => 'ACTIVE', 'created_by' => $actor->id]);
        $traceId = (string) Str::uuid();

        $filters = SearchCompaniesRequest::fromFilters([
            'country' => 'US', 'status' => 'PENDING', 'per_page' => '1', 'page' => '2',
        ], $actor);
        $this->assertSame(1, $filters->getPerPage());
        $this->assertSame(2, $filters->getPage());
        $page = app(CompanyService::class)->searchCompanies($actor, $filters, $traceId);

        $this->assertSame(2, $page->getTotal());
        $this->assertSame(2, $page->getPage());
        $this->assertSame(1, $page->getPerPage());
        $this->assertSame($beta->id, $page->getData()[0]->getId());
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertDatabaseHas('audit_events', [
            'company_id' => $beta->id, 'actor_id' => $actor->id,
            'operation' => 'API-01.01.01-003', 'trace_id' => $traceId,
        ]);
    }

    public function test_search_filters_are_validated_without_an_http_session(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);
        $this->expectException(ValidationException::class);

        SearchCompaniesRequest::fromFilters(['per_page' => 101], $actor);
    }

    #[DataProvider('restrictedOperations')]
    public function test_service_uses_the_explicit_actor_instead_of_the_ambient_superadministrator(string $operation, string $exceptionClass): void
    {
        $ambientActor = User::factory()->create(['is_superadmin' => true]);
        $actor = User::factory()->create(['is_superadmin' => false]);
        $company = Company::factory()->create(['created_by' => $ambientActor->id]);
        $this->actingAs($ambientActor);
        $service = app(CompanyService::class);
        $traceId = (string) Str::uuid();
        $this->expectException($exceptionClass);

        $requestKey = (string) Str::uuid();
        try {
            match ($operation) {
                'registerCompany' => $service->registerCompany($actor, RegisterCompanyRequest::fromPayload($this->payload(), $actor, $requestKey), $requestKey, $traceId),
                'searchCompanies' => $service->searchCompanies($actor, SearchCompaniesRequest::fromFilters([], $ambientActor), $traceId),
                'getCompany' => $service->getCompany($actor, $company->id, $traceId),
            };
        } finally {
            $this->assertDatabaseCount('companies', 1);
            $this->assertDatabaseCount('api_requests', 0);
            $this->assertDatabaseCount('audit_events', 0);
        }
    }

    public static function restrictedOperations(): array
    {
        return [
            'registration denied' => ['registerCompany', AuthorizationException::class],
            'listing denied' => ['searchCompanies', AuthorizationException::class],
            'foreign company hidden' => ['getCompany', ModelNotFoundException::class],
        ];
    }

    private function payload(): array
    {
        return json_decode(file_get_contents(base_path('../contratos/alta-ejemplo.json')), true, flags: JSON_THROW_ON_ERROR);
    }
}
