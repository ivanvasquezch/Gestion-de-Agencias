<?php

namespace App\Services\Companies;

use App\Domain\Companies\CompanyTransitionResponse;
use App\Domain\Companies\GetCompanyLogoResponse;
use App\Domain\Companies\GetCompanyResponse;
use App\Domain\Companies\RegisterCompanyRequest;
use App\Domain\Companies\RegisterCompanyResponse;
use App\Domain\Companies\SearchCompaniesRequest;
use App\Domain\Companies\SearchCompaniesResponse;
use App\Domain\Companies\UploadCompanyLogoResponse;
use App\Models\User;

interface CompanyService
{
    public function registerCompany(User $actor, RegisterCompanyRequest $request, string $requestKey, string $traceId): RegisterCompanyResponse;

    public function searchCompanies(User $actor, SearchCompaniesRequest $searchCompaniesRequest, string $traceId): SearchCompaniesResponse;

    public function uploadCompanyLogo(User $actor, string $companyId, \SplFileInfo $file, string $requestKey, string $traceId): UploadCompanyLogoResponse;

    public function getCompanyLogo(User $actor, string $companyId, string $traceId): GetCompanyLogoResponse;

    public function getCompany(User $actor, string $companyId, string $traceId): GetCompanyResponse;

    public function activateCompany(User $actor, string $companyId, int $expectedVersion, string $requestKey, string $traceId): CompanyTransitionResponse;

    public function suspendCompany(User $actor, string $companyId, int $expectedVersion, string $reason, string $requestKey, string $traceId): CompanyTransitionResponse;

    public function reactivateCompany(User $actor, string $companyId, int $expectedVersion, string $requestKey, string $traceId): CompanyTransitionResponse;

    public function deactivateCompany(User $actor, string $companyId, int $expectedVersion, string $reason, string $requestKey, string $traceId): CompanyTransitionResponse;

    public function reinstateCompany(User $actor, string $companyId, int $expectedVersion, string $requestKey, string $traceId): CompanyTransitionResponse;
}
