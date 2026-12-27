<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Companies\CompanyReasonRequest;
use App\Domain\Companies\CompanyTransitionRequest;
use App\Domain\Companies\CompanyTransitionResponse;
use App\Domain\Companies\GetCompanyLogoResponse;
use App\Domain\Companies\GetCompanyResponse;
use App\Domain\Companies\RegisterCompanyRequest;
use App\Domain\Companies\RegisterCompanyResponse;
use App\Domain\Companies\SearchCompaniesRequest;
use App\Domain\Companies\SearchCompaniesResponse;
use App\Domain\Companies\UploadCompanyLogoRequest;
use App\Domain\Companies\UploadCompanyLogoResponse;
use App\Exceptions\CompanyOperationException;
use App\Http\Controllers\Controller;
use App\Services\Companies\CompanyService;
use Illuminate\Http\Request;

class CompanyController extends Controller
{
    public function __construct(private CompanyService $companies) {}

    public function registerCompany(RegisterCompanyRequest $registerCompanyRequest): RegisterCompanyResponse
    {
        return $this->companies->registerCompany($registerCompanyRequest->user(), $registerCompanyRequest,
            $registerCompanyRequest->header('Idempotency-Key'), $registerCompanyRequest->attributes->get('trace_id'));
    }

    public function uploadCompanyLogo(UploadCompanyLogoRequest $uploadCompanyLogoRequest): UploadCompanyLogoResponse
    {
        return $this->companies->uploadCompanyLogo(
            $uploadCompanyLogoRequest->user(), $uploadCompanyLogoRequest->validated('company_id'), $uploadCompanyLogoRequest->file('file'),
            $uploadCompanyLogoRequest->header('Idempotency-Key'), $uploadCompanyLogoRequest->attributes->get('trace_id'),
        );
    }

    public function getCompanyLogo(Request $request, string $companyId): GetCompanyLogoResponse
    {
        return $this->companies->getCompanyLogo($request->user(), $companyId, $request->attributes->get('trace_id'));
    }

    public function getCompany(Request $request, string $companyId): GetCompanyResponse
    {
        return $this->companies->getCompany($request->user(), $companyId, $request->attributes->get('trace_id'));
    }

    public function searchCompanies(SearchCompaniesRequest $searchCompaniesRequest): SearchCompaniesResponse
    {
        return $this->companies->searchCompanies($searchCompaniesRequest->user(), $searchCompaniesRequest, $searchCompaniesRequest->attributes->get('trace_id'));
    }

    public function activateCompany(CompanyTransitionRequest $companyTransitionRequest, string $companyId): CompanyTransitionResponse
    {
        return $this->companies->activateCompany(
            $companyTransitionRequest->user(), $companyId, $this->parseIfMatch($companyTransitionRequest),
            $companyTransitionRequest->header('Idempotency-Key'), $companyTransitionRequest->attributes->get('trace_id'),
        );
    }

    public function suspendCompany(CompanyReasonRequest $companyReasonRequest, string $companyId): CompanyTransitionResponse
    {
        return $this->companies->suspendCompany(
            $companyReasonRequest->user(), $companyId, $this->parseIfMatch($companyReasonRequest),
            $companyReasonRequest->validated('reason'), $companyReasonRequest->header('Idempotency-Key'),
            $companyReasonRequest->attributes->get('trace_id'),
        );
    }

    public function reactivateCompany(CompanyTransitionRequest $companyTransitionRequest, string $companyId): CompanyTransitionResponse
    {
        return $this->companies->reactivateCompany(
            $companyTransitionRequest->user(), $companyId, $this->parseIfMatch($companyTransitionRequest),
            $companyTransitionRequest->header('Idempotency-Key'), $companyTransitionRequest->attributes->get('trace_id'),
        );
    }

    public function deactivateCompany(CompanyReasonRequest $companyReasonRequest, string $companyId): CompanyTransitionResponse
    {
        return $this->companies->deactivateCompany(
            $companyReasonRequest->user(), $companyId, $this->parseIfMatch($companyReasonRequest),
            $companyReasonRequest->validated('reason'), $companyReasonRequest->header('Idempotency-Key'),
            $companyReasonRequest->attributes->get('trace_id'),
        );
    }

    public function reinstateCompany(CompanyTransitionRequest $companyTransitionRequest, string $companyId): CompanyTransitionResponse
    {
        return $this->companies->reinstateCompany(
            $companyTransitionRequest->user(), $companyId, $this->parseIfMatch($companyTransitionRequest),
            $companyTransitionRequest->header('Idempotency-Key'), $companyTransitionRequest->attributes->get('trace_id'),
        );
    }

    private function parseIfMatch(Request $request): int
    {
        $ifMatch = $request->header('If-Match');
        if ($ifMatch === null || trim($ifMatch) === '') {
            throw new CompanyOperationException('IF_MATCH_REQUIRED', 'Debe enviar el encabezado If-Match con la versión actual.', 428);
        }
        $trimmed = trim($ifMatch);
        if (preg_match('/^"[1-9][0-9]*"$/D', $trimmed) !== 1) {
            throw new CompanyOperationException('INVALID_IF_MATCH', 'El encabezado If-Match debe tener el formato "N".', 412);
        }

        return (int) trim($trimmed, '"');
    }
}
