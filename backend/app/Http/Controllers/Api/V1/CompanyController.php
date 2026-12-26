<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\GetCompanyResponse;
use App\Domain\Companies\RegisterCompanyRequest;
use App\Domain\Companies\RegisterCompanyResponse;
use App\Domain\Companies\SearchCompaniesRequest;
use App\Domain\Companies\SearchCompaniesResponse;
use App\Domain\Companies\UploadCompanyLogoRequest;
use App\Domain\Companies\UploadCompanyLogoResponse;
use App\Http\Controllers\Controller;
use App\Services\Companies\CompanyService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CompanyController extends Controller
{
    public function __construct(private CompanyService $companies) {}

    public function registerCompany(RegisterCompanyRequest $request): JsonResponse
    {
        $result = $this->companies->registerCompany($request->user(), $request->validated(),
            $request->header('Idempotency-Key'), $request->attributes->get('trace_id'));

        return (new RegisterCompanyResponse($result))->response()->setStatusCode(201)
            ->header('ETag', '"'.$result['data']['version'].'"')
            ->header('Location', route('companies.getCompany', ['companyId' => $result['data']['id']]))
            ->header('X-Api-Id', 'API-01.01.01-001');
    }

    public function uploadCompanyLogo(UploadCompanyLogoRequest $request): JsonResponse
    {
        $result = $this->companies->uploadCompanyLogo(
            $request->user(), $request->validated('company_id'), $request->file('file'),
            $request->header('Idempotency-Key'), $request->attributes->get('trace_id'),
        );

        return (new UploadCompanyLogoResponse($result))->response()->setStatusCode(201)
            ->header('ETag', '"'.$result['version'].'"')->header('X-Api-Id', 'API-01.01.01-011');
    }

    public function getCompanyLogo(Request $request, string $companyId): Response
    {
        $image = $this->companies->getCompanyLogo($request->user(), $companyId, $request->attributes->get('trace_id'));

        return response($image['bytes'], 200, [
            'Content-Type' => $image['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Api-Id' => 'API-01.01.01-012',
        ]);
    }

    public function getCompany(Request $request, string $companyId): JsonResponse
    {
        $company = $this->companies->getCompany($request->user(), $companyId, $request->attributes->get('trace_id'));

        return response()->json(['data' => (new GetCompanyResponse($company))->resolve($request), 'warnings' => []])
            ->header('ETag', '"'.$company->version.'"')->header('X-Api-Id', 'API-01.01.01-004');
    }

    public function searchCompanies(SearchCompaniesRequest $request): JsonResponse
    {
        $page = $this->companies->searchCompanies($request->user(), $request->validated(), $request->attributes->get('trace_id'));

        return (new SearchCompaniesResponse($page))->response()->header('X-Api-Id', 'API-01.01.01-003');
    }
}
