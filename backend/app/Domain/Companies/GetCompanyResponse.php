<?php

namespace App\Domain\Companies;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GetCompanyResponse extends CompanyResultResource
{
    public function __construct(CompanyDetails $data)
    {
        parent::__construct($data, []);
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('ETag', '"'.$this->getData()->getVersion().'"')
            ->header('X-Api-Id', 'API-01.01.01-004');
    }
}
