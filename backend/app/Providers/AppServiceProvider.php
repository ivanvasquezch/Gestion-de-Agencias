<?php

namespace App\Providers;

use App\Models\Company;
use App\Policies\CompanyPolicy;
use App\Services\Companies\CompanyService;
use App\Services\Companies\CompanyServiceImpl;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CompanyService::class, CompanyServiceImpl::class);
    }

    public function boot(): void
    {
        Gate::policy(Company::class, CompanyPolicy::class);
        Gate::define('companies.create', [CompanyPolicy::class, 'create']);
        Gate::define('companies.list', [CompanyPolicy::class, 'viewAny']);
        Gate::define('companies.view', [CompanyPolicy::class, 'view']);
        Gate::define('companies.logo.upload', [CompanyPolicy::class, 'uploadCompanyLogo']);
        Gate::define('companies.activate', [CompanyPolicy::class, 'activate']);
        Gate::define('companies.suspend', [CompanyPolicy::class, 'suspend']);
        Gate::define('companies.reactivate', [CompanyPolicy::class, 'reactivate']);
        Gate::define('companies.deactivate', [CompanyPolicy::class, 'deactivate']);
        Gate::define('companies.reinstate', [CompanyPolicy::class, 'reinstate']);
        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $identity = is_string($email) ? mb_strtolower(trim($email)) : '<invalid>';

            return [
                Limit::perMinute(30)->by('login-ip:'.$request->ip()),
                Limit::perMinute(5)->by('login-identity:'.hash('sha256', $identity.'|'.$request->ip())),
            ];
        });
        RateLimiter::for('companies', fn (Request $request) => Limit::perMinute(120)->by($request->user()?->id ?? $request->ip()));
    }
}
