<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\DB;

class CompanyPolicy
{
    public function create(User $user): bool
    {
        return $user->enabled && $user->is_superadmin && $this->tokenAllows($user, 'companies.create');
    }

    public function uploadCompanyLogo(User $user): bool
    {
        return $user->enabled && $user->is_superadmin && $this->tokenAllows($user, 'companies.logo.upload');
    }

    public function activate(User $user): bool
    {
        return $user->enabled && $user->is_superadmin && $this->tokenAllows($user, 'companies.activate');
    }

    public function suspend(User $user): bool
    {
        return $user->enabled && $user->is_superadmin && $this->tokenAllows($user, 'companies.suspend');
    }

    public function reactivate(User $user): bool
    {
        return $user->enabled && $user->is_superadmin && $this->tokenAllows($user, 'companies.reactivate');
    }

    public function deactivate(User $user): bool
    {
        return $user->enabled && $user->is_superadmin && $this->tokenAllows($user, 'companies.deactivate');
    }

    public function reinstate(User $user): bool
    {
        return $user->enabled && $user->is_superadmin && $this->tokenAllows($user, 'companies.reinstate');
    }

    public function viewAny(User $user): bool
    {
        return $user->enabled && $this->tokenAllows($user, 'companies.list') && ($user->is_superadmin || DB::table('company_users')
            ->where('user_id', $user->id)->where('enabled', true)->where('role_code', 'admin')->exists());
    }

    public function view(User $user, Company $company): Response
    {
        if (! $user->enabled || ! $this->tokenAllows($user, 'companies.view')) {
            return Response::deny('La cuenta no está habilitada.');
        }

        return Company::query()->visibleTo($user)->whereKey($company->id)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    private function tokenAllows(User $user, string $ability): bool
    {
        return $user->currentAccessToken() === null || $user->tokenCan($ability);
    }
}
