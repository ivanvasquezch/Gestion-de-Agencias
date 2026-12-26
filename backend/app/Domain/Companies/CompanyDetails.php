<?php

namespace App\Domain\Companies;

use App\Models\Company;

class CompanyDetails
{
    /**
     * @return array<string, mixed>
     */
    public static function fromModel(Company $company): array
    {
        $data = array_fill_keys(Company::INPUT_FIELDS, null);
        foreach (Company::INPUT_FIELDS as $field) {
            $data[$field] = $company->getAttribute($field);
        }
        $data['incorporation_date'] = $company->incorporation_date?->format('Y-m-d');

        return array_merge(['id' => $company->id, 'code' => $company->code], $data, [
            'status' => $company->status, 'version' => $company->version,
            'created_at' => $company->created_at->toISOString(), 'updated_at' => $company->updated_at->toISOString(),
            'created_by' => $company->created_by, 'updated_by' => $company->updated_by,
        ]);
    }
}
