<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\User;
use App\Support\Companies\CompanyAudit;
use App\Support\Companies\CompanyMapper;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CompanyLifecycleTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function actAsSuperadmin(): User
    {
        $user = User::factory()->create(['is_superadmin' => true, 'enabled' => true]);
        $this->actingAs($user);

        return $user;
    }

    private function transition(
        string $companyId,
        string $action,
        ?string $ifMatch = '"1"',
        array $body = [],
        ?string $key = null,
    ): TestResponse {
        $headers = [
            'Idempotency-Key' => $key ?? (string) Str::uuid(),
            'Accept' => 'application/json',
        ];
        if ($ifMatch !== null) {
            $headers['If-Match'] = $ifMatch;
        }

        return $this->postJson("/api/v1/companies/{$companyId}/{$action}", $body, $headers);
    }

    public function test_company_details_expose_only_the_public_contract(): void
    {
        $company = Company::factory()->create();
        $company->internal_notes = 'Privado';
        $details = app(CompanyMapper::class)->details($company);
        $contract = json_decode(file_get_contents(base_path('../contratos/openapi.json')), true, flags: JSON_THROW_ON_ERROR);
        $expected = array_keys($contract['components']['schemas']['CompanyDetails']['properties']);

        $this->assertEqualsCanonicalizing($expected, array_keys($details->toArray()));
        $this->assertSame($company->legal_name, $details->getLegalName());
        $this->assertArrayNotHasKey('internal_notes', $details->toArray());
        $this->assertArrayNotHasKey('tax_key', $details->toArray());
    }

    public function test_full_lifecycle_transitions_persist_history_outbox_and_audit(): void
    {
        $this->actAsSuperadmin();
        $company = Company::factory()->create(['status' => 'PENDING', 'version' => 1]);

        $activated = $this->transition($company->id, 'activate', '"1"')
            ->assertOk()
            ->assertHeader('ETag', '"2"')
            ->assertHeader('X-Api-Id', 'API-01.01.01-006')
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonPath('data.version', 2)
            ->assertJsonPath('data.code', $company->code)
            ->assertJsonPath('warnings', []);

        $this->assertDatabaseHas('company_transitions', [
            'company_id' => $company->id, 'previous_status' => 'PENDING', 'next_status' => 'ACTIVE', 'reason' => null,
        ]);
        $this->assertDatabaseHas('company_outbox', [
            'company_id' => $company->id, 'event_name' => 'company.activated', 'company_version' => 2,
        ]);
        $this->assertDatabaseHas('audit_events', ['company_id' => $company->id, 'operation' => 'API-01.01.01-006']);
        $this->assertSame($company->id, $activated->json('data.id'));

        $this->transition($company->id, 'suspend', '"2"', ['reason' => 'Revisión administrativa.'])
            ->assertOk()
            ->assertHeader('ETag', '"3"')
            ->assertHeader('X-Api-Id', 'API-01.01.01-007')
            ->assertJsonPath('data.status', 'SUSPENDED')
            ->assertJsonPath('data.version', 3);

        $this->assertDatabaseHas('company_transitions', [
            'company_id' => $company->id, 'previous_status' => 'ACTIVE', 'next_status' => 'SUSPENDED',
            'reason' => 'Revisión administrativa.',
        ]);

        $this->transition($company->id, 'reactivate', '"3"')
            ->assertOk()
            ->assertHeader('ETag', '"4"')
            ->assertHeader('X-Api-Id', 'API-01.01.01-008')
            ->assertJsonPath('data.status', 'ACTIVE')
            ->assertJsonPath('data.version', 4);

        $this->assertDatabaseHas('company_outbox', [
            'company_id' => $company->id, 'event_name' => 'company.reactivated', 'company_version' => 4,
        ]);

        $this->transition($company->id, 'deactivate', '"4"', ['reason' => 'Cese solicitado.'])
            ->assertOk()
            ->assertHeader('ETag', '"5"')
            ->assertHeader('X-Api-Id', 'API-01.01.01-009')
            ->assertJsonPath('data.status', 'INACTIVE')
            ->assertJsonPath('data.version', 5);

        $this->transition($company->id, 'reinstate', '"5"')
            ->assertOk()
            ->assertHeader('ETag', '"6"')
            ->assertHeader('X-Api-Id', 'API-01.01.01-010')
            ->assertJsonPath('data.status', 'PENDING')
            ->assertJsonPath('data.version', 6)
            ->assertJsonPath('data.id', $company->id)
            ->assertJsonPath('data.code', $company->code);

        $this->assertDatabaseCount('company_transitions', 5);
        $this->assertDatabaseCount('company_outbox', 2);
        $this->assertDatabaseCount('audit_events', 5);
    }

    public function test_deactivate_is_allowed_from_pending_and_suspended(): void
    {
        $this->actAsSuperadmin();
        $pending = Company::factory()->create(['status' => 'PENDING', 'version' => 1]);
        $suspended = Company::factory()->create(['status' => 'SUSPENDED', 'version' => 3]);

        $this->transition($pending->id, 'deactivate', '"1"', ['reason' => 'Cancelada antes de activar.'])
            ->assertOk()->assertJsonPath('data.status', 'INACTIVE');
        $this->transition($suspended->id, 'deactivate', '"3"', ['reason' => 'Baja definitiva.'])
            ->assertOk()->assertJsonPath('data.status', 'INACTIVE');
    }

    public function test_invalid_transitions_if_match_and_version_conflicts(): void
    {
        $this->actAsSuperadmin();
        $company = Company::factory()->create(['status' => 'PENDING', 'version' => 2]);

        $this->transition($company->id, 'activate', null)
            ->assertStatus(428)->assertJsonPath('code', 'IF_MATCH_REQUIRED');
        $this->transition($company->id, 'activate', '2')
            ->assertStatus(412)->assertJsonPath('code', 'INVALID_IF_MATCH');
        $this->transition($company->id, 'activate', '"1"')
            ->assertStatus(412)->assertJsonPath('code', 'VERSION_CONFLICT');

        $this->transition($company->id, 'suspend', '"2"', ['reason' => 'No activa.'])
            ->assertConflict()->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->transition($company->id, 'reactivate', '"2"')
            ->assertConflict()->assertJsonPath('code', 'INVALID_TRANSITION');
        $this->transition($company->id, 'reinstate', '"2"')
            ->assertConflict()->assertJsonPath('code', 'INVALID_TRANSITION');
    }

    public function test_idempotency_replays_same_request_and_rejects_conflicting_payload(): void
    {
        $this->actAsSuperadmin();
        $company = Company::factory()->create(['status' => 'PENDING', 'version' => 1]);
        $key = (string) Str::uuid();

        $first = $this->transition($company->id, 'activate', '"1"', [], $key)
            ->assertOk()->assertHeader('ETag', '"2"');
        $this->transition($company->id, 'activate', '"1"', [], $key)
            ->assertOk()->assertHeader('ETag', '"2"')->assertExactJson($first->json());
        $this->transition($company->id, 'activate', '"2"', [], $key)
            ->assertConflict()->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');

        $this->assertDatabaseCount('company_transitions', 1);
        $this->assertDatabaseCount('company_outbox', 1);
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertDatabaseCount('api_requests', 1);
    }

    public function test_reason_and_body_validation(): void
    {
        $this->actAsSuperadmin();
        $active = Company::factory()->create(['status' => 'ACTIVE', 'version' => 2]);

        $this->transition($active->id, 'suspend', '"2"', ['reason' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->transition($active->id, 'suspend', '"2"', ['reason' => str_repeat('a', 501)])
            ->assertUnprocessable()->assertJsonValidationErrors(['reason']);
        $this->transition($active->id, 'suspend', '"2"', ['reason' => 'Motivo válido.', 'extra' => 'x'])
            ->assertUnprocessable()->assertJsonValidationErrors(['extra']);

        $pending = Company::factory()->create(['status' => 'PENDING', 'version' => 1]);
        $this->transition($pending->id, 'activate', '"1"', ['unexpected' => true])
            ->assertUnprocessable()->assertJsonValidationErrors(['unexpected']);
        $this->postJson("/api/v1/companies/{$pending->id}/activate", [], [
            'If-Match' => '"1"', 'Idempotency-Key' => 'not-a-uuid', 'Accept' => 'application/json',
        ])->assertUnprocessable()->assertJsonValidationErrors(['Idempotency-Key']);
    }

    public function test_authorization_enforces_superadmin_and_token_abilities(): void
    {
        $company = Company::factory()->create(['status' => 'PENDING', 'version' => 1]);

        $this->transition($company->id, 'activate', '"1"')->assertUnauthorized();

        $admin = User::factory()->create(['is_superadmin' => false, 'enabled' => true]);
        DB::table('company_users')->insert([
            'company_id' => $company->id, 'user_id' => $admin->id, 'role_code' => 'admin', 'enabled' => true,
        ]);
        $this->actingAs($admin);
        $this->transition($company->id, 'activate', '"1"')->assertForbidden();

        $super = User::factory()->create(['is_superadmin' => true, 'enabled' => true]);
        Sanctum::actingAs($super, ['companies.view']);
        $this->transition($company->id, 'activate', '"1"')->assertForbidden();

        Sanctum::actingAs($super, ['companies.activate']);
        $this->transition($company->id, 'activate', '"1"')->assertOk();
    }

    public function test_audit_failure_rolls_back_transition(): void
    {
        $this->actAsSuperadmin();
        $company = Company::factory()->create(['status' => 'PENDING', 'version' => 1]);

        $this->mock(CompanyAudit::class, function ($mock): void {
            $mock->shouldReceive('record')->once()->andThrow(new \RuntimeException('audit failure'));
        });

        $this->transition($company->id, 'activate', '"1"')->assertStatus(500);

        $this->assertSame('PENDING', $company->fresh()->status);
        $this->assertSame(1, $company->fresh()->version);
        $this->assertDatabaseCount('company_transitions', 0);
        $this->assertDatabaseCount('company_outbox', 0);
        $this->assertDatabaseCount('api_requests', 0);
    }
}
