<?php

namespace App\Domain\Companies;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RegisterCompanyResponse extends CompanyResultResource
{
    /** @param list<string> $warnings */
    public function __construct(CompanyDetails $data, array $warnings = [])
    {
        parent::__construct($data, $warnings);
    }

    /** @param array{data: array<string, int|string|null>, warnings: list<string>} $snapshot */
    public static function fromSnapshot(array $snapshot): self
    {
        return new self(CompanyDetails::fromArray($snapshot['data']), $snapshot['warnings']);
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $company = $this->getData();
        $response->setStatusCode(201)
            ->header('ETag', '"'.$company->getVersion().'"')
            ->header('Location', route('companies.getCompany', ['companyId' => $company->getId()]))
            ->header('X-Api-Id', 'API-01.01.01-001');
    }
}
