<?php

namespace App\Domain\Companies;

final readonly class CompanyDetails
{
    public function __construct(
        private string $id,
        private string $code,
        private string $legalName,
        private ?string $tradeName,
        private ?string $taxType,
        private ?string $taxNumber,
        private string $organizationType,
        private string $incorporationCountry,
        private ?string $incorporationDate,
        private string $country,
        private ?string $region,
        private ?string $county,
        private string $city,
        private string $addressLine1,
        private ?string $addressLine2,
        private ?string $postalCode,
        private string $phone,
        private ?string $secondaryPhone,
        private string $email,
        private ?string $website,
        private ?string $logoId,
        private ?string $description,
        private string $contactFirstName,
        private string $contactLastName,
        private ?string $contactPosition,
        private string $contactPhone,
        private string $contactEmail,
        private string $status,
        private int $version,
        private string $createdAt,
        private string $updatedAt,
        private string $createdBy,
        private string $updatedBy,
    ) {}

    /** @param array<string, int|string|null> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['id'],
            code: $data['code'],
            legalName: $data['legal_name'],
            tradeName: $data['trade_name'],
            taxType: $data['tax_type'],
            taxNumber: $data['tax_number'],
            organizationType: $data['organization_type'],
            incorporationCountry: $data['incorporation_country'],
            incorporationDate: $data['incorporation_date'],
            country: $data['country'],
            region: $data['region'],
            county: $data['county'],
            city: $data['city'],
            addressLine1: $data['address_line1'],
            addressLine2: $data['address_line2'],
            postalCode: $data['postal_code'],
            phone: $data['phone'],
            secondaryPhone: $data['secondary_phone'],
            email: $data['email'],
            website: $data['website'],
            logoId: $data['logo_id'],
            description: $data['description'],
            contactFirstName: $data['contact_first_name'],
            contactLastName: $data['contact_last_name'],
            contactPosition: $data['contact_position'],
            contactPhone: $data['contact_phone'],
            contactEmail: $data['contact_email'],
            status: $data['status'],
            version: $data['version'],
            createdAt: $data['created_at'],
            updatedAt: $data['updated_at'],
            createdBy: $data['created_by'],
            updatedBy: $data['updated_by'],
        );
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function getLegalName(): string
    {
        return $this->legalName;
    }

    public function getTradeName(): ?string
    {
        return $this->tradeName;
    }

    public function getTaxType(): ?string
    {
        return $this->taxType;
    }

    public function getTaxNumber(): ?string
    {
        return $this->taxNumber;
    }

    public function getOrganizationType(): string
    {
        return $this->organizationType;
    }

    public function getIncorporationCountry(): string
    {
        return $this->incorporationCountry;
    }

    public function getIncorporationDate(): ?string
    {
        return $this->incorporationDate;
    }

    public function getCountry(): string
    {
        return $this->country;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }

    public function getCounty(): ?string
    {
        return $this->county;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    public function getAddressLine1(): string
    {
        return $this->addressLine1;
    }

    public function getAddressLine2(): ?string
    {
        return $this->addressLine2;
    }

    public function getPostalCode(): ?string
    {
        return $this->postalCode;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    public function getSecondaryPhone(): ?string
    {
        return $this->secondaryPhone;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function getLogoId(): ?string
    {
        return $this->logoId;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function getContactFirstName(): string
    {
        return $this->contactFirstName;
    }

    public function getContactLastName(): string
    {
        return $this->contactLastName;
    }

    public function getContactPosition(): ?string
    {
        return $this->contactPosition;
    }

    public function getContactPhone(): string
    {
        return $this->contactPhone;
    }

    public function getContactEmail(): string
    {
        return $this->contactEmail;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function getCreatedAt(): string
    {
        return $this->createdAt;
    }

    public function getUpdatedAt(): string
    {
        return $this->updatedAt;
    }

    public function getCreatedBy(): string
    {
        return $this->createdBy;
    }

    public function getUpdatedBy(): string
    {
        return $this->updatedBy;
    }

    /** @return array<string, int|string|null> */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'legal_name' => $this->legalName,
            'trade_name' => $this->tradeName,
            'tax_type' => $this->taxType,
            'tax_number' => $this->taxNumber,
            'organization_type' => $this->organizationType,
            'incorporation_country' => $this->incorporationCountry,
            'incorporation_date' => $this->incorporationDate,
            'country' => $this->country,
            'region' => $this->region,
            'county' => $this->county,
            'city' => $this->city,
            'address_line1' => $this->addressLine1,
            'address_line2' => $this->addressLine2,
            'postal_code' => $this->postalCode,
            'phone' => $this->phone,
            'secondary_phone' => $this->secondaryPhone,
            'email' => $this->email,
            'website' => $this->website,
            'logo_id' => $this->logoId,
            'description' => $this->description,
            'contact_first_name' => $this->contactFirstName,
            'contact_last_name' => $this->contactLastName,
            'contact_position' => $this->contactPosition,
            'contact_phone' => $this->contactPhone,
            'contact_email' => $this->contactEmail,
            'status' => $this->status,
            'version' => $this->version,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'created_by' => $this->createdBy,
            'updated_by' => $this->updatedBy,
        ];
    }
}
