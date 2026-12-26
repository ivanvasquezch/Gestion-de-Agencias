<?php

namespace App\Domain\Companies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GetCompanyResponse extends JsonResource
{
    public function toArray(Request $request): array
    {
        return CompanyDetails::fromModel($this->resource);
    }
}
