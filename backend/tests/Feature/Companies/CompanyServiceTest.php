<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\User;
use App\Services\Companies\CompanyService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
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
        $result = $service->registerCompany($actor, $this->payload(), $requestKey, (string) Str::uuid());

        $this->assertSame($result, $service->registerCompany($actor, $this->payload(), $requestKey, (string) Str::uuid()));
        $company = $service->getCompany($actor, $result['data']['id'], (string) Str::uuid());
        $page = $service->searchCompanies($actor, [], (string) Str::uuid());

        $this->assertInstanceOf(Company::class, $company);
        $this->assertInstanceOf(LengthAwarePaginator::class, $page);
        $this->assertSame($company->id, $result['data']['id']);
        $this->assertSame('PENDING', $result['data']['status']);
        $this->assertSame([], $result['warnings']);
        $this->assertSame($company->id, $page->sole()->id);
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

        $page = app(CompanyService::class)->searchCompanies($actor, [
            'country' => 'US', 'status' => 'PENDING', 'per_page' => 1, 'page' => 2,
        ], $traceId);

        $this->assertSame(2, $page->total());
        $this->assertSame(2, $page->currentPage());
        $this->assertSame(1, $page->perPage());
        $this->assertSame($beta->id, $page->sole()->id);
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertDatabaseHas('audit_events', [
            'company_id' => $beta->id, 'actor_id' => $actor->id,
            'operation' => 'API-01.01.01-003', 'trace_id' => $traceId,
        ]);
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

        try {
            match ($operation) {
                'registerCompany' => $service->registerCompany($actor, $this->payload(), (string) Str::uuid(), $traceId),
                'searchCompanies' => $service->searchCompanies($actor, [], $traceId),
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
