<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\User;
use App\Support\Companies\CompanyAudit;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Tests\TestCase;

class CompanyApiTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[Group('CA-001')]
    #[Group('CA-007')]
    #[Group('CA-048')]
    public function test_administrative_registration_creates_pending_company_and_protected_audit(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);
        $this->actingAs($actor);

        $response = $this->store($this->payload());

        $response->assertCreated()->assertJsonPath('data.status', 'PENDING')->assertJsonPath('data.code', 'COM-000001')
            ->assertJsonPath('data.version', 1)->assertJsonPath('data.created_by', $actor->id)
            ->assertJsonPath('warnings', [])->assertJsonMissingPath('data.tax_key')->assertHeader('ETag', '"1"')
            ->assertHeader('X-Api-Id', 'API-01.01.01-001');
        $this->assertTrue(Str::isUuid($response->json('data.id')));
        $response->assertHeader('Location', url('/api/v1/companies/'.$response->json('data.id')));
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseCount('company_users', 0);
        $this->assertDatabaseCount('company_outbox', 0);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 2]);
        $this->assertDatabaseHas('company_transitions', [
            'company_id' => $response->json('data.id'), 'actor_id' => $actor->id,
            'previous_status' => null, 'next_status' => 'PENDING', 'reason' => null,
        ]);
        $audit = DB::table('audit_events')->where('operation', 'API-01.01.01-001')->sole();
        $this->assertSame($actor->id, $audit->actor_id);
        $this->assertSame($response->json('data.id'), $audit->company_id);
        $this->assertTrue(Str::isUuid($audit->trace_id));
        $this->assertStringNotContainsString('00-0000001', $audit->protected_changes);
        $changes = json_decode($audit->protected_changes, true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame($response->json(), json_decode(Crypt::decryptString($changes['after']), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_registration_and_consultation_require_authentication(): void
    {
        $this->store($this->payload())->assertUnauthorized()->assertJsonPath('code', 'UNAUTHENTICATED');
        $this->getJson('/api/v1/companies')->assertUnauthorized();
        $this->getJson('/api/v1/companies/'.Str::uuid())->assertUnauthorized();

        $this->assertDatabaseCount('companies', 0);
    }

    #[Group('CA-010')]
    public function test_a_company_administrator_cannot_use_global_registration(): void
    {
        $actor = User::factory()->create();
        $company = Company::factory()->create();
        $this->membership($actor, $company);
        $this->actingAs($actor);

        $this->store($this->payload())->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');

        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('audit_events', 0);
        $this->assertDatabaseCount('api_requests', 0);
    }

    #[Group('CA-004')]
    public function test_required_fields_are_reported_without_writing_anything(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));

        $response = $this->store([]);

        $response->assertUnprocessable()->assertJsonPath('code', 'VALIDATION_ERROR')->assertJsonValidationErrors([
            'legal_name', 'organization_type', 'incorporation_country', 'country', 'city', 'address_line1',
            'phone', 'email', 'contact_first_name', 'contact_last_name', 'contact_phone', 'contact_email', 'region', 'postal_code',
        ]);
        $this->assertStringContainsString('obligatorio', $response->json('errors.legal_name.0'));
        $this->assertTrue(Str::isUuid($response->json('trace_id')));
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('audit_events', 0);
        $this->assertDatabaseCount('api_requests', 0);
    }

    #[Group('CA-052')]
    #[DataProvider('invalidInputs')]
    public function test_invalid_company_input_is_rejected(array $overrides, string $field): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));

        $response = $this->store($this->payload($overrides));

        $response->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 1]);
    }

    public static function invalidInputs(): array
    {
        return [
            'blank legal name' => [['legal_name' => '   '], 'legal_name'],
            'long legal name' => [['legal_name' => str_repeat('a', 201)], 'legal_name'],
            'future date' => [['incorporation_date' => '2999-01-01'], 'incorporation_date'],
            'disabled country' => [['country' => 'MX'], 'country'],
            'unknown state' => [['region' => 'ZZ'], 'region'],
            'invalid ZIP' => [['postal_code' => 'abc'], 'postal_code'],
            'invalid telephone' => [['phone' => '+123'], 'phone'],
            'invalid email' => [['contact_email' => 'not-an-email'], 'contact_email'],
            'invalid EIN' => [['tax_number' => 'abc'], 'tax_number'],
            'missing tax type' => [['tax_type' => null], 'tax_type'],
            'missing tax number' => [['tax_number' => null], 'tax_number'],
            'HTML description' => [['description' => '<script>alert(1)</script>'], 'description'],
            'unsafe website' => [['website' => 'javascript:alert(1)'], 'website'],
            'unsupported organization' => [['organization_type' => 'unknown'], 'organization_type'],
        ];
    }

    #[DataProvider('systemControlledInputs')]
    public function test_clients_cannot_assign_system_fields(string $field, mixed $value): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));

        $this->store($this->payload([$field => $value]))->assertUnprocessable()->assertJsonValidationErrors($field)
            ->assertJsonPath('errors.'.$field.'.0', 'Este campo no se admite en el alta de compañías.');

        $this->assertDatabaseCount('companies', 0);
    }

    public static function systemControlledInputs(): array
    {
        return [
            ['status', 'ACTIVE'], ['id', '00000000-0000-4000-8000-000000000001'], ['code', 'COM-999999'],
            ['created_by', '00000000-0000-4000-8000-000000000001'], ['version', 55], ['tax_key', str_repeat('a', 64)],
            ['is_superadmin', true],
        ];
    }

    public function test_idempotency_key_is_required(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));

        $this->postJson('/api/v1/companies', $this->payload())->assertUnprocessable()->assertJsonValidationErrors('Idempotency-Key');

        $this->assertDatabaseCount('companies', 0);
    }

    public function test_retry_returns_the_same_snapshot_without_duplicate_writes(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $key = (string) Str::uuid();
        $first = $this->store($this->payload(), $key)->assertCreated();

        $retry = $this->store($this->payload(['tax_number' => '000000001']), $key);

        $retry->assertCreated()->assertExactJson($first->json())
            ->assertHeader('ETag', '"1"')
            ->assertHeader('Location', route('companies.getCompany', ['companyId' => $first->json('data.id')]))
            ->assertHeader('X-Api-Id', 'API-01.01.01-001');
        $this->assertDatabaseCount('company_transitions', 1);
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertDatabaseCount('api_requests', 1);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 2]);
    }

    public function test_reusing_a_key_with_another_payload_returns_409(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $key = (string) Str::uuid();
        $this->store($this->payload(), $key)->assertCreated();

        $this->store($this->payload(['legal_name' => 'Changed']), $key)->assertConflict()->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');

        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('audit_events', 1);
    }

    public function test_expired_request_key_is_not_reused(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $key = (string) Str::uuid();
        $this->store($this->payload(), $key)->assertCreated();
        DB::table('api_requests')->update(['expires_at' => now()->subDay()->format('Y-m-d H:i:s.u')]);

        $this->store($this->payload(), $key)->assertConflict()->assertJsonPath('code', 'IDEMPOTENCY_EXPIRED');

        $this->assertDatabaseCount('companies', 1);
    }

    public function test_disabled_actor_cannot_retrieve_an_idempotent_response(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);
        $this->actingAs($actor);
        $key = (string) Str::uuid();
        $this->store($this->payload(), $key)->assertCreated();
        DB::table('users')->where('id', $actor->id)->update(['enabled' => false]);

        $this->store($this->payload(), $key)->assertForbidden();

        $this->assertDatabaseCount('audit_events', 1);
    }

    #[Group('CA-005')]
    public function test_normalized_duplicate_tax_identity_returns_409_without_advancing_code(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $this->store($this->payload())->assertCreated();

        $response = $this->store($this->payload(['legal_name' => 'Another company', 'tax_number' => '000000001']));

        $response->assertConflict()->assertJsonPath('code', 'DUPLICATE_TAX_IDENTITY');
        $this->assertStringNotContainsString('00-0000001', $response->getContent());
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('api_requests', 1);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 2]);
    }

    #[Group('CA-006')]
    public function test_similar_names_warn_without_blocking_different_tax_identities(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $this->store($this->payload(['trade_name' => 'Norte Viajes']))->assertCreated();

        $response = $this->store($this->payload(['trade_name' => 'Norte Viajes', 'tax_number' => '00-0000002']));

        $response->assertCreated()->assertJsonPath('warnings.0', 'Existe una posible coincidencia de nombre; revise los datos.');
        $this->assertDatabaseCount('companies', 2);
    }

    #[Group('CA-009')]
    public function test_audit_failure_rolls_back_company_code_and_idempotency(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $this->mock(CompanyAudit::class, function ($mock): void {
            $mock->shouldReceive('record')->once()->andThrow(new RuntimeException('forced-storage-failure'));
        });

        $response = $this->store($this->payload());

        $response->assertStatus(500)->assertJsonPath('code', 'INTERNAL_ERROR');
        $this->assertStringNotContainsString('forced-storage-failure', $response->getContent());
        $this->assertDatabaseCount('company_transitions', 0);
        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('audit_events', 0);
        $this->assertDatabaseCount('api_requests', 0);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 1]);
    }

    public function test_missing_tax_service_configuration_fails_without_partial_records(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        config(['companies.tax_hash_key' => null]);

        $this->store($this->payload())->assertStatus(503)->assertJsonPath('code', 'TAX_SERVICE_UNAVAILABLE');

        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_tax_identity_is_optional_for_a_pending_company(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));

        $response = $this->store($this->payload(['tax_type' => null, 'tax_number' => null]));

        $response->assertCreated()->assertJsonPath('data.tax_type', null)->assertJsonPath('data.tax_number', null);
        $this->assertDatabaseHas('companies', ['id' => $response->json('data.id'), 'tax_key' => null]);
    }

    public function test_member_can_read_own_company_with_etag(): void
    {
        $actor = User::factory()->create();
        $company = Company::factory()->create();
        $this->membership($actor, $company);
        $this->actingAs($actor);

        $this->getJson('/api/v1/companies/'.$company->id)->assertOk()->assertJsonPath('data.id', $company->id)
            ->assertHeader('ETag', '"1"')->assertHeader('X-Api-Id', 'API-01.01.01-004')->assertJsonMissingPath('data.tax_key');
    }

    #[Group('CA-015')]
    #[Group('CA-051')]
    public function test_other_company_and_nonexistent_company_both_return_404(): void
    {
        $actor = User::factory()->create();
        $own = Company::factory()->create();
        $other = Company::factory()->create();
        $this->membership($actor, $own);
        $this->actingAs($actor);

        $otherResponse = $this->getJson('/api/v1/companies/'.$other->id)->assertNotFound();
        $missingResponse = $this->getJson('/api/v1/companies/'.Str::uuid())->assertNotFound();

        $this->assertSame($otherResponse->json('code'), $missingResponse->json('code'));
        $this->assertSame($otherResponse->json('message'), $missingResponse->json('message'));
        $this->assertDatabaseCount('audit_events', 0);
        $this->patchJson('/api/v1/companies/'.$other->id, ['legal_name' => 'Forbidden'])->assertStatus(405);
        $this->assertDatabaseHas('companies', ['id' => $other->id, 'legal_name' => $other->legal_name]);
    }

    #[Group('CA-011')]
    #[Group('CA-012')]
    #[Group('CA-013')]
    #[Group('CA-014')]
    public function test_superadministrator_can_filter_search_and_paginate_summaries(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);
        Company::factory()->create(['legal_name' => 'Zulu', 'status' => 'ACTIVE']);
        $alpha = Company::factory()->create(['legal_name' => 'Alpha', 'status' => 'PENDING']);
        Company::factory()->create(['legal_name' => 'Beta', 'status' => 'PENDING']);
        $this->actingAs($actor);

        $this->getJson('/api/v1/companies?status=PENDING&country=US&per_page=1')->assertOk()->assertHeader('X-Api-Id', 'API-01.01.01-003')
            ->assertJsonPath('total', 2)->assertJsonPath('per_page', 1)->assertJsonPath('data.0.id', $alpha->id)
            ->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.tax_number');
        $this->getJson('/api/v1/companies?q=Zulu')->assertOk()->assertJsonPath('total', 1);
        $this->getJson('/api/v1/companies?q=Missing')->assertOk()->assertJsonPath('total', 0)->assertJsonPath('data', []);
    }

    #[Group('CA-011')]
    public function test_search_returns_only_summary_fields_with_company_email_and_nullable_region(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $companies = collect(['GA', null])->map(fn (?string $region, int $index) => Company::factory()->create([
            'legal_name' => 'Summary '.$index,
            'trade_name' => $index === 0 ? 'Demo' : null,
            'region' => $region,
            'email' => "office{$index}@example.test",
            'contact_email' => "contact{$index}@example.test",
        ]));

        $this->getJson('/api/v1/companies')->assertOk()->assertExactJson([
            'data' => $companies->map(fn (Company $company) => $company->only([
                'id', 'code', 'legal_name', 'trade_name', 'country', 'region', 'email', 'status',
            ]))->all(),
            'page' => 1,
            'per_page' => 20,
            'total' => 2,
        ]);
    }

    #[Group('CA-051')]
    public function test_member_listing_excludes_other_companies_even_when_searching_their_names(): void
    {
        $actor = User::factory()->create();
        $own = Company::factory()->create(['legal_name' => 'Own company']);
        Company::factory()->create(['legal_name' => 'Secret other company']);
        $this->membership($actor, $own);
        $this->actingAs($actor);

        $this->getJson('/api/v1/companies')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('data.0.id', $own->id);
        $this->getJson('/api/v1/companies?q=Secret')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_search_does_not_treat_user_percent_as_a_wildcard(): void
    {
        Company::factory()->create(['legal_name' => 'Ordinary company']);
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));

        $this->getJson('/api/v1/companies?q=%25')->assertOk()->assertJsonPath('total', 0);
    }

    public function test_tax_search_uses_normalized_identity_and_superadministrator_reads_are_audited(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $companyId = $this->store($this->payload())->assertCreated()->json('data.id');

        $this->getJson('/api/v1/companies?q=000000001')->assertOk()->assertJsonPath('data.0.id', $companyId);
        $this->getJson('/api/v1/companies/'.$companyId)->assertOk();

        $this->assertDatabaseHas('audit_events', ['company_id' => $companyId, 'operation' => 'API-01.01.01-003']);
        $this->assertDatabaseHas('audit_events', ['company_id' => $companyId, 'operation' => 'API-01.01.01-004']);
    }

    public function test_another_actors_logo_is_rejected(): void
    {
        $owner = User::factory()->create();
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $logoId = (string) Str::uuid();
        DB::table('logo_uploads')->insert([
            'id' => $logoId, 'owner_id' => $owner->id, 'object_key' => 'company-logos/'.$logoId.'.png',
            'media_type' => 'image/png', 'size_bytes' => 100, 'expires_at' => now()->addHour()->format('Y-m-d H:i:s.u'),
        ]);

        $this->store($this->payload(['logo_id' => $logoId]))->assertUnprocessable()->assertJsonValidationErrors('logo_id');

        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseHas('logo_uploads', ['id' => $logoId, 'claimed_at' => null]);
    }

    public function test_frontend_registration_requires_csrf_in_normal_runtime(): void
    {
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));
        $this->app->instance('env', 'local');

        try {
            $this->withHeaders(['Origin' => 'http://localhost:5173'])->store($this->payload())->assertStatus(419);
        } finally {
            $this->app->instance('env', 'testing');
        }

        $this->assertDatabaseCount('companies', 0);
    }

    public function test_owned_valid_logo_is_claimed_once(): void
    {
        Storage::fake('local');
        $actor = User::factory()->create(['is_superadmin' => true]);
        $this->actingAs($actor);
        $id = (string) Str::uuid();
        $path = 'company-logos/'.$id.'.png';
        $bytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aFZQAAAAASUVORK5CYII=');
        Storage::disk('local')->put($path, $bytes);
        DB::table('logo_uploads')->insert([
            'id' => $id, 'owner_id' => $actor->id, 'object_key' => $path, 'media_type' => 'image/png',
            'size_bytes' => strlen($bytes), 'expires_at' => now()->addHour()->format('Y-m-d H:i:s.u'),
        ]);

        $this->store($this->payload(['logo_id' => $id]))->assertCreated()->assertJsonPath('data.logo_id', $id);
        $this->store($this->payload(['logo_id' => $id, 'tax_number' => '00-0000002']))
            ->assertUnprocessable()->assertJsonValidationErrors('logo_id');

        $this->assertNotNull(DB::table('logo_uploads')->where('id', $id)->value('claimed_at'));
        $this->assertDatabaseCount('companies', 1);
    }

    #[DataProvider('unavailableLogoConditions')]
    public function test_invalid_or_unavailable_logo_is_not_linked(string $condition): void
    {
        Storage::fake('local');
        $actor = User::factory()->create(['is_superadmin' => true]);
        $this->actingAs($actor);
        $id = (string) Str::uuid();
        $extension = $condition === 'extension' ? 'jpg' : 'png';
        $path = 'company-logos/'.$id.'.'.$extension;
        $bytes = $condition === 'content' ? 'not an image' : base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aFZQAAAAASUVORK5CYII=');
        if ($condition !== 'missing') {
            Storage::disk('local')->put($path, $bytes);
        }
        DB::table('logo_uploads')->insert([
            'id' => $id, 'owner_id' => $actor->id, 'object_key' => $path,
            'media_type' => $condition === 'mime' ? 'image/jpeg' : 'image/png',
            'size_bytes' => $condition === 'size' ? 1 : strlen($bytes),
            'expires_at' => ($condition === 'expired' ? now()->subHour() : now()->addHour())->format('Y-m-d H:i:s.u'),
            'claimed_at' => $condition === 'claimed' ? now()->format('Y-m-d H:i:s.u') : null,
        ]);

        $this->store($this->payload(['logo_id' => $id]))->assertUnprocessable()->assertJsonValidationErrors('logo_id');

        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public static function unavailableLogoConditions(): array
    {
        return [['expired'], ['claimed'], ['missing'], ['content'], ['extension'], ['size'], ['mime']];
    }

    public function test_a_bearer_token_without_create_ability_cannot_register_companies(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);
        $token = $actor->createToken('read-only', ['companies.view'])->plainTextToken;

        $this->withToken($token)->store($this->payload())->assertForbidden();

        $this->assertDatabaseCount('companies', 0);
        $this->assertDatabaseCount('audit_events', 0);
    }

    public function test_a_create_only_token_can_retry_its_original_registration(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);
        $token = $actor->createToken('registration', ['companies.create'])->plainTextToken;
        $key = (string) Str::uuid();
        $this->withToken($token);
        $first = $this->store($this->payload(), $key)->assertCreated();

        $this->store($this->payload(), $key)->assertCreated()->assertExactJson($first->json());
        $this->getJson('/api/v1/companies/'.$first->json('data.id'))->assertForbidden();
        $this->getJson('/api/v1/companies')->assertForbidden();

        $this->assertDatabaseCount('companies', 1);
    }

    private function store(array $payload, ?string $key = null): TestResponse
    {
        return $this->postJson('/api/v1/companies', $payload, ['Idempotency-Key' => $key ?? (string) Str::uuid()]);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(json_decode(file_get_contents(base_path('../contratos/alta-ejemplo.json')), true, flags: JSON_THROW_ON_ERROR), $overrides);
    }

    private function membership(User $user, Company $company): void
    {
        DB::table('company_users')->insert(['company_id' => $company->id, 'user_id' => $user->id, 'role_code' => 'admin', 'enabled' => true]);
    }
}
