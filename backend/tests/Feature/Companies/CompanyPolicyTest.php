<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CompanyPolicyTest extends TestCase
{
    use LazilyRefreshDatabase;

    #[DataProvider('actorPermissions')]
    public function test_registration_permission_is_limited_to_enabled_superadministrators(array $attributes, bool $expected): void
    {
        $user = User::factory()->create($attributes);

        $this->assertSame($expected, Gate::forUser($user)->allows('create', Company::class));
    }

    public static function actorPermissions(): array
    {
        return [
            'enabled superadministrator' => [['enabled' => true, 'is_superadmin' => true], true],
            'disabled superadministrator' => [['enabled' => false, 'is_superadmin' => true], false],
            'company administrator' => [['enabled' => true, 'is_superadmin' => false], false],
            'disabled ordinary account' => [['enabled' => false, 'is_superadmin' => false], false],
        ];
    }

    #[DataProvider('membershipPermissions')]
    public function test_company_access_requires_an_enabled_administrator_membership(string $role, bool $enabled, bool $expected): void
    {
        $user = User::factory()->create();
        $company = Company::factory()->create();
        DB::table('company_users')->insert([
            'company_id' => $company->id, 'user_id' => $user->id, 'role_code' => $role, 'enabled' => $enabled,
        ]);

        $result = Gate::forUser($user)->inspect('view', $company);

        $this->assertSame($expected, $result->allowed());
        $this->assertSame($expected, Gate::forUser($user)->allows('viewAny', Company::class));
        if (! $expected) {
            $this->assertSame(404, $result->status());
        }
    }

    public static function membershipPermissions(): array
    {
        return [
            'enabled administrator' => ['admin', true, true],
            'disabled membership' => ['admin', false, false],
            'unprivileged member' => ['member', true, false],
        ];
    }

    public function test_disabled_accounts_cannot_view_even_with_membership(): void
    {
        $user = User::factory()->create(['enabled' => false]);
        $company = Company::factory()->create();
        DB::table('company_users')->insert(['company_id' => $company->id, 'user_id' => $user->id, 'role_code' => 'admin']);

        $result = Gate::forUser($user)->inspect('view', $company);

        $this->assertFalse($result->allowed());
        $this->assertFalse(Gate::forUser($user)->allows('viewAny', Company::class));
    }

    public function test_global_administrator_can_view_across_companies_but_members_cannot(): void
    {
        $global = User::factory()->create(['is_superadmin' => true]);
        $member = User::factory()->create();
        $company = Company::factory()->create();

        $this->assertTrue(Gate::forUser($global)->allows('view', $company));
        $this->assertSame(404, Gate::forUser($member)->inspect('view', $company)->status());
    }
}
