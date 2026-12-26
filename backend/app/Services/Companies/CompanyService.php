<?php

namespace App\Services\Companies;

use App\Models\Company;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

interface CompanyService
{
    /**
     * @param  array<string, mixed>  $data
     * @return array{data: array<string, mixed>, warnings: list<string>}
     */
    public function registerCompany(User $actor, array $data, string $requestKey, string $traceId): array;

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Company>
     */
    public function searchCompanies(User $actor, array $filters, string $traceId): LengthAwarePaginator;

    public function uploadCompanyLogo(User $actor, string $companyId, \SplFileInfo $file, string $requestKey, string $traceId): array;

    /** @return array{bytes: string, mime: string} */
    public function getCompanyLogo(User $actor, string $companyId, string $traceId): array;

    public function getCompany(User $actor, string $companyId, string $traceId): Company;
}
