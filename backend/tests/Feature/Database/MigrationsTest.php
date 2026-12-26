<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class MigrationsTest extends TestCase
{
    use LazilyRefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $connection = config('database.connections.'.config('database.default'));

        if (config('database.default') !== 'mariadb'
            || $connection['database'] !== 'ga_pruebas'
            || $connection['username'] !== 'ga_test'
            || $connection['host'] !== '127.0.0.1'
            || (int) $connection['port'] !== 3307) {
            throw new LogicException('Las pruebas de migraciones solo pueden usar ga_pruebas con ga_test en 127.0.0.1:3307.');
        }
    }

    public function test_users_receive_uuid_safe_defaults_and_microsecond_dates(): void
    {
        $this->travelTo(Carbon::parse('2026-12-22 12:00:00.123456', 'UTC'));

        $user = User::factory()->create()->fresh();

        $this->assertTrue(Str::isUuid($user->id));
        $this->assertTrue($user->enabled);
        $this->assertFalse($user->is_superadmin);
        $this->assertSame('2026-12-22 12:00:00.123456', $user->created_at->format('Y-m-d H:i:s.u'));
        $this->assertSame('2026-12-22 12:00:00.123456', $user->email_verified_at->format('Y-m-d H:i:s.u'));
        $this->assertDatabaseHas('users', ['id' => $user->id]);
    }

    public function test_sanctum_tokens_resolve_their_uuid_user(): void
    {
        $user = User::factory()->create();

        $issuedToken = $user->createToken('migration-test');
        $token = $issuedToken->accessToken->fresh();

        $this->assertSame($user->id, $token->tokenable_id);
        $this->assertTrue($token->tokenable->is($user));
    }

    public function test_company_membership_subscription_and_audit_can_reference_uuid_records(): void
    {
        $user = User::factory()->create();
        $company = $this->companyAttributes($user);
        $auditId = (string) Str::uuid();

        DB::transaction(function () use ($user, $company, $auditId): void {
            DB::table('companies')->insert($company);
            DB::table('company_users')->insert([
                'company_id' => $company['id'], 'user_id' => $user->id, 'role_code' => 'admin',
            ]);
            DB::table('subscriptions')->insert([
                'company_id' => $company['id'], 'plan_code' => 'demo', 'status' => 'PENDING', 'limits_json' => '{}',
            ]);
            DB::table('audit_events')->insert([
                'id' => $auditId, 'company_id' => $company['id'], 'actor_id' => $user->id,
                'operation' => 'company.created', 'result' => 'success', 'trace_id' => (string) Str::uuid(),
                'occurred_at' => $company['created_at'], 'protected_changes' => null,
            ]);
        });

        $this->assertDatabaseHas('companies', ['id' => $company['id'], 'status' => 'PENDING', 'version' => 1]);
        $this->assertDatabaseHas('company_users', ['company_id' => $company['id'], 'user_id' => $user->id, 'enabled' => 1]);
        $this->assertDatabaseHas('subscriptions', ['company_id' => $company['id'], 'status' => 'PENDING']);
        $this->assertDatabaseHas('audit_events', ['id' => $auditId, 'actor_id' => $user->id]);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 1]);
    }

    #[DataProvider('invalidCompanyValues')]
    public function test_company_rejects_invalid_state_version_or_partial_tax_identity(array $overrides): void
    {
        $user = User::factory()->create();
        $company = $this->companyAttributes($user, $overrides);

        $this->assertDatabaseRejects(fn () => DB::table('companies')->insert($company), 4025);

        $this->assertDatabaseCount('companies', 0);
    }

    public static function invalidCompanyValues(): array
    {
        return [
            'unknown state' => [['status' => 'UNKNOWN']],
            'zero version' => [['version' => 0]],
            'tax type only' => [['tax_type' => 'EIN']],
            'tax number only' => [['tax_number' => '00-0000001']],
            'tax key only' => [['tax_key' => str_repeat('a', 64)]],
            'tax identity without key' => [['tax_type' => 'EIN', 'tax_number' => '00-0000001']],
        ];
    }

    #[DataProvider('duplicateCompanyValues')]
    public function test_company_rejects_duplicate_code_or_tax_identity(array $sharedValues): void
    {
        $user = User::factory()->create();
        $first = $this->companyAttributes($user, $sharedValues);
        $second = $this->companyAttributes($user, array_merge(['code' => 'COM-000002'], $sharedValues));
        DB::table('companies')->insert($first);

        $this->assertDatabaseRejects(fn () => DB::table('companies')->insert($second), 1062);

        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseHas('companies', ['id' => $first['id']]);
    }

    public static function duplicateCompanyValues(): array
    {
        return [
            'commercial code' => [['code' => 'COM-000001']],
            'tax identity' => [['tax_type' => 'EIN', 'tax_number' => '00-0000001', 'tax_key' => str_repeat('a', 64)]],
        ];
    }

    public function test_companies_without_tax_identity_can_coexist(): void
    {
        $user = User::factory()->create();

        DB::table('companies')->insert([
            $this->companyAttributes($user),
            $this->companyAttributes($user, ['code' => 'COM-000002']),
        ]);

        $this->assertDatabaseCount('companies', 2);
    }

    #[DataProvider('invalidLogoSizes')]
    public function test_logos_reject_empty_or_oversized_files(int $size): void
    {
        $user = User::factory()->create();
        $logo = $this->logoAttributes($user, $size);

        $this->assertDatabaseRejects(fn () => DB::table('logo_uploads')->insert($logo), 4025);

        $this->assertDatabaseCount('logo_uploads', 0);
    }

    public static function invalidLogoSizes(): array
    {
        return ['empty' => [0], 'above five megabytes' => [5242881]];
    }

    public function test_a_five_megabyte_logo_can_only_be_linked_to_one_company(): void
    {
        $user = User::factory()->create();
        $logo = $this->logoAttributes($user, 5242880);
        DB::table('logo_uploads')->insert($logo);
        DB::table('companies')->insert($this->companyAttributes($user, ['logo_id' => $logo['id']]));
        $second = $this->companyAttributes($user, ['code' => 'COM-000002', 'logo_id' => $logo['id']]);

        $this->assertDatabaseRejects(fn () => DB::table('companies')->insert($second), 1062);

        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseHas('logo_uploads', ['id' => $logo['id'], 'size_bytes' => 5242880]);
    }

    public function test_membership_rejects_a_nonexistent_company(): void
    {
        $user = User::factory()->create();
        $membership = ['company_id' => (string) Str::uuid(), 'user_id' => $user->id, 'role_code' => 'admin'];

        $this->assertDatabaseRejects(fn () => DB::table('company_users')->insert($membership), 1452);

        $this->assertDatabaseCount('company_users', 0);
    }

    public function test_subscription_rejects_an_unknown_state(): void
    {
        $user = User::factory()->create();
        $company = $this->companyAttributes($user);
        DB::table('companies')->insert($company);
        $subscription = ['company_id' => $company['id'], 'plan_code' => 'demo', 'status' => 'UNKNOWN', 'limits_json' => '{}'];

        $this->assertDatabaseRejects(fn () => DB::table('subscriptions')->insert($subscription), 4025);

        $this->assertDatabaseCount('subscriptions', 0);
    }

    #[DataProvider('transitionsWithoutReasons')]
    public function test_suspension_and_deactivation_require_a_nonblank_reason(string $nextStatus, ?string $reason): void
    {
        $user = User::factory()->create();
        $company = $this->companyAttributes($user);
        DB::table('companies')->insert($company);
        $transition = [
            'id' => (string) Str::uuid(), 'company_id' => $company['id'], 'actor_id' => $user->id,
            'previous_status' => 'ACTIVE', 'next_status' => $nextStatus, 'reason' => $reason,
            'occurred_at' => $company['created_at'],
        ];

        $this->assertDatabaseRejects(fn () => DB::table('company_transitions')->insert($transition), 4025);

        $this->assertDatabaseCount('company_transitions', 0);
    }

    public static function transitionsWithoutReasons(): array
    {
        return [
            'suspend null' => ['SUSPENDED', null],
            'suspend empty' => ['SUSPENDED', ''],
            'suspend spaces' => ['SUSPENDED', '   '],
            'deactivate null' => ['INACTIVE', null],
            'deactivate empty' => ['INACTIVE', ''],
            'deactivate spaces' => ['INACTIVE', '   '],
        ];
    }

    public function test_transition_with_a_reason_preserves_microsecond_dates(): void
    {
        $user = User::factory()->create();
        $company = $this->companyAttributes($user);
        DB::table('companies')->insert($company);
        $transition = [
            'id' => (string) Str::uuid(), 'company_id' => $company['id'], 'actor_id' => $user->id,
            'previous_status' => 'ACTIVE', 'next_status' => 'SUSPENDED', 'reason' => 'Revision administrativa de prueba',
            'occurred_at' => '2026-12-22 12:00:00.123456',
        ];

        DB::table('company_transitions')->insert($transition);

        $this->assertDatabaseHas('company_transitions', $transition);
    }

    public function test_audited_companies_cannot_be_physically_deleted(): void
    {
        $user = User::factory()->create();
        $company = $this->companyAttributes($user);
        DB::table('companies')->insert($company);
        $auditId = (string) Str::uuid();
        DB::table('audit_events')->insert([
            'id' => $auditId, 'company_id' => $company['id'], 'actor_id' => $user->id,
            'operation' => 'company.created', 'result' => 'success', 'trace_id' => (string) Str::uuid(),
            'occurred_at' => $company['created_at'],
        ]);

        $this->assertDatabaseRejects(fn () => DB::table('companies')->where('id', $company['id'])->delete(), 1451);

        $this->assertDatabaseHas('companies', ['id' => $company['id']]);
        $this->assertDatabaseHas('audit_events', ['id' => $auditId]);
    }

    public function test_outbox_deduplicates_events_per_company_and_version(): void
    {
        $user = User::factory()->create();
        $company = $this->companyAttributes($user, ['status' => 'ACTIVE']);
        DB::table('companies')->insert($company);
        $event = [
            'id' => (string) Str::uuid(), 'company_id' => $company['id'], 'event_name' => 'company.activated',
            'company_version' => 1, 'created_at' => $company['created_at'],
        ];
        DB::table('company_outbox')->insert($event);
        $duplicate = array_replace($event, ['id' => (string) Str::uuid()]);

        $this->assertDatabaseRejects(fn () => DB::table('company_outbox')->insert($duplicate), 1062);
        DB::table('company_outbox')->insert(array_replace($event, ['id' => (string) Str::uuid(), 'company_version' => 2]));

        $this->assertDatabaseCount('company_outbox', 2);
    }

    public function test_idempotency_keys_are_unique_per_actor(): void
    {
        $firstUser = User::factory()->create();
        $secondUser = User::factory()->create();
        $request = [
            'actor_id' => $firstUser->id, 'request_key' => (string) Str::uuid(), 'request_hash' => str_repeat('a', 64),
            'expires_at' => '2026-12-23 12:00:00.000000',
        ];
        DB::table('api_requests')->insert($request);

        $this->assertDatabaseRejects(fn () => DB::table('api_requests')->insert($request), 1062);
        DB::table('api_requests')->insert(array_replace($request, ['actor_id' => $secondUser->id]));

        $this->assertDatabaseCount('api_requests', 2);
    }

    private function assertDatabaseRejects(callable $operation, int $errorNumber): void
    {
        try {
            $operation();
        } catch (QueryException $exception) {
            $this->assertSame($errorNumber, $exception->errorInfo[1]);

            return;
        }

        $this->fail('La base acepto una operacion que deberia rechazar.');
    }

    private function companyAttributes(User $user, array $overrides = []): array
    {
        return array_replace([
            'id' => (string) Str::uuid(), 'code' => 'COM-000001', 'legal_name' => 'Demo local LLC',
            'organization_type' => 'LLC', 'incorporation_country' => 'US', 'country' => 'US',
            'city' => 'Dacula', 'address_line1' => '100 Example Lane', 'phone' => '+16785550101',
            'email' => 'demo@example.test', 'contact_first_name' => 'Ana', 'contact_last_name' => 'Prado',
            'contact_phone' => '+16785550102', 'contact_email' => 'ana@example.test', 'status' => 'PENDING',
            'created_at' => '2026-12-22 12:00:00.123456', 'updated_at' => '2026-12-22 12:00:00.123456',
            'created_by' => $user->id, 'updated_by' => $user->id,
        ], $overrides);
    }

    private function logoAttributes(User $user, int $size): array
    {
        $logoId = (string) Str::uuid();

        return [
            'id' => $logoId, 'owner_id' => $user->id, 'object_key' => 'demo/'.$logoId.'.png',
            'media_type' => 'image/png', 'size_bytes' => $size, 'expires_at' => '2026-12-23 12:00:00.000000',
        ];
    }
}
