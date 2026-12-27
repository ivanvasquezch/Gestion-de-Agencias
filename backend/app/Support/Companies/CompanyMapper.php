<?php

namespace App\Support\Companies;

use App\Domain\Companies\CompanyDetails;
use App\Domain\Companies\CompanySummaryResponse;
use App\Models\Company;

final class CompanyMapper
{
    public function summary(Company $company): CompanySummaryResponse
    {
        return new CompanySummaryResponse(
            id: $company->id,
            code: $company->code,
            legalName: $company->legal_name,
            tradeName: $company->trade_name,
            country: $company->country,
            region: $company->region,
            email: $company->email,
            status: $company->status,
        );
    }

    public function details(Company $company): CompanyDetails
    {
        return new CompanyDetails(
            id: $company->id,
            code: $company->code,
            legalName: $company->legal_name,
            tradeName: $company->trade_name,
            taxType: $company->tax_type,
            taxNumber: $company->tax_number,
            organizationType: $company->organization_type,
            incorporationCountry: $company->incorporation_country,
            incorporationDate: $company->incorporation_date?->format('Y-m-d'),
            country: $company->country,
            region: $company->region,
            county: $company->county,
            city: $company->city,
            addressLine1: $company->address_line1,
            addressLine2: $company->address_line2,
            postalCode: $company->postal_code,
            phone: $company->phone,
            secondaryPhone: $company->secondary_phone,
            email: $company->email,
            website: $company->website,
            logoId: $company->logo_id,
            description: $company->description,
            contactFirstName: $company->contact_first_name,
            contactLastName: $company->contact_last_name,
            contactPosition: $company->contact_position,
            contactPhone: $company->contact_phone,
            contactEmail: $company->contact_email,
            status: $company->status,
            version: $company->version,
            createdAt: $company->created_at->toISOString(),
            updatedAt: $company->updated_at->toISOString(),
            createdBy: $company->created_by,
            updatedBy: $company->updated_by,
        );
    }
}
