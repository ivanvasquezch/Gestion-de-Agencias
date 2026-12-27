<?php

namespace App\Domain\Companies;

use App\Domain\Common\BaseRequest;
use App\Support\Companies\TaxIdentity;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegisterCompanyRequest extends BaseRequest
{
    private string $legalName;

    private ?string $tradeName = null;

    private ?string $taxType = null;

    private ?string $taxNumber = null;

    private string $organizationType;

    private string $incorporationCountry;

    private ?string $incorporationDate = null;

    private string $country;

    private string $region;

    private ?string $county = null;

    private string $city;

    private string $addressLine1;

    private ?string $addressLine2 = null;

    private string $postalCode;

    private string $phone;

    private ?string $secondaryPhone = null;

    private string $email;

    private ?string $website = null;

    private ?string $logoId = null;

    private ?string $description = null;

    private string $contactFirstName;

    private string $contactLastName;

    private ?string $contactPosition = null;

    private string $contactPhone;

    private string $contactEmail;

    protected function hydrate(array $data): void
    {
        $this->setLegalName($data['legal_name']);
        $this->setTradeName($data['trade_name'] ?? null);
        $this->setTaxType($data['tax_type'] ?? null);
        $this->setTaxNumber($data['tax_number'] ?? null);
        $this->setOrganizationType($data['organization_type']);
        $this->setIncorporationCountry($data['incorporation_country']);
        $this->setIncorporationDate($data['incorporation_date'] ?? null);
        $this->setCountry($data['country']);
        $this->setRegion($data['region']);
        $this->setCounty($data['county'] ?? null);
        $this->setCity($data['city']);
        $this->setAddressLine1($data['address_line1']);
        $this->setAddressLine2($data['address_line2'] ?? null);
        $this->setPostalCode($data['postal_code']);
        $this->setPhone($data['phone']);
        $this->setSecondaryPhone($data['secondary_phone'] ?? null);
        $this->setEmail($data['email']);
        $this->setWebsite($data['website'] ?? null);
        $this->setLogoId($data['logo_id'] ?? null);
        $this->setDescription($data['description'] ?? null);
        $this->setContactFirstName($data['contact_first_name']);
        $this->setContactLastName($data['contact_last_name']);
        $this->setContactPosition($data['contact_position'] ?? null);
        $this->setContactPhone($data['contact_phone']);
        $this->setContactEmail($data['contact_email']);
    }

    /** @return array<string, string|null> */
    public function companyFields(): array
    {
        return [
            'legal_name' => $this->getLegalName(),
            'trade_name' => $this->getTradeName(),
            'tax_type' => $this->getTaxType(),
            'tax_number' => $this->getTaxNumber(),
            'organization_type' => $this->getOrganizationType(),
            'incorporation_country' => $this->getIncorporationCountry(),
            'incorporation_date' => $this->getIncorporationDate(),
            'country' => $this->getCountry(),
            'region' => $this->getRegion(),
            'county' => $this->getCounty(),
            'city' => $this->getCity(),
            'address_line1' => $this->getAddressLine1(),
            'address_line2' => $this->getAddressLine2(),
            'postal_code' => $this->getPostalCode(),
            'phone' => $this->getPhone(),
            'secondary_phone' => $this->getSecondaryPhone(),
            'email' => $this->getEmail(),
            'website' => $this->getWebsite(),
            'logo_id' => $this->getLogoId(),
            'description' => $this->getDescription(),
            'contact_first_name' => $this->getContactFirstName(),
            'contact_last_name' => $this->getContactLastName(),
            'contact_position' => $this->getContactPosition(),
            'contact_phone' => $this->getContactPhone(),
            'contact_email' => $this->getContactEmail(),
        ];
    }

    public function getLegalName(): string
    {
        return $this->legalName;
    }

    protected function setLegalName(string $legalName): void
    {
        $this->legalName = $legalName;
    }

    public function getTradeName(): ?string
    {
        return $this->tradeName;
    }

    protected function setTradeName(?string $tradeName): void
    {
        $this->tradeName = $tradeName;
    }

    public function getTaxType(): ?string
    {
        return $this->taxType;
    }

    protected function setTaxType(?string $taxType): void
    {
        $this->taxType = $taxType;
    }

    public function getTaxNumber(): ?string
    {
        return $this->taxNumber;
    }

    protected function setTaxNumber(?string $taxNumber): void
    {
        $this->taxNumber = $taxNumber;
    }

    public function getOrganizationType(): string
    {
        return $this->organizationType;
    }

    protected function setOrganizationType(string $organizationType): void
    {
        $this->organizationType = $organizationType;
    }

    public function getIncorporationCountry(): string
    {
        return $this->incorporationCountry;
    }

    protected function setIncorporationCountry(string $incorporationCountry): void
    {
        $this->incorporationCountry = $incorporationCountry;
    }

    public function getIncorporationDate(): ?string
    {
        return $this->incorporationDate;
    }

    protected function setIncorporationDate(?string $incorporationDate): void
    {
        $this->incorporationDate = $incorporationDate;
    }

    public function getCountry(): string
    {
        return $this->country;
    }

    protected function setCountry(string $country): void
    {
        $this->country = $country;
    }

    public function getRegion(): string
    {
        return $this->region;
    }

    protected function setRegion(string $region): void
    {
        $this->region = $region;
    }

    public function getCounty(): ?string
    {
        return $this->county;
    }

    protected function setCounty(?string $county): void
    {
        $this->county = $county;
    }

    public function getCity(): string
    {
        return $this->city;
    }

    protected function setCity(string $city): void
    {
        $this->city = $city;
    }

    public function getAddressLine1(): string
    {
        return $this->addressLine1;
    }

    protected function setAddressLine1(string $addressLine1): void
    {
        $this->addressLine1 = $addressLine1;
    }

    public function getAddressLine2(): ?string
    {
        return $this->addressLine2;
    }

    protected function setAddressLine2(?string $addressLine2): void
    {
        $this->addressLine2 = $addressLine2;
    }

    public function getPostalCode(): string
    {
        return $this->postalCode;
    }

    protected function setPostalCode(string $postalCode): void
    {
        $this->postalCode = $postalCode;
    }

    public function getPhone(): string
    {
        return $this->phone;
    }

    protected function setPhone(string $phone): void
    {
        $this->phone = $phone;
    }

    public function getSecondaryPhone(): ?string
    {
        return $this->secondaryPhone;
    }

    protected function setSecondaryPhone(?string $secondaryPhone): void
    {
        $this->secondaryPhone = $secondaryPhone;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    protected function setEmail(string $email): void
    {
        $this->email = $email;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    protected function setWebsite(?string $website): void
    {
        $this->website = $website;
    }

    public function getLogoId(): ?string
    {
        return $this->logoId;
    }

    protected function setLogoId(?string $logoId): void
    {
        $this->logoId = $logoId;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    protected function setDescription(?string $description): void
    {
        $this->description = $description;
    }

    public function getContactFirstName(): string
    {
        return $this->contactFirstName;
    }

    protected function setContactFirstName(string $contactFirstName): void
    {
        $this->contactFirstName = $contactFirstName;
    }

    public function getContactLastName(): string
    {
        return $this->contactLastName;
    }

    protected function setContactLastName(string $contactLastName): void
    {
        $this->contactLastName = $contactLastName;
    }

    public function getContactPosition(): ?string
    {
        return $this->contactPosition;
    }

    protected function setContactPosition(?string $contactPosition): void
    {
        $this->contactPosition = $contactPosition;
    }

    public function getContactPhone(): string
    {
        return $this->contactPhone;
    }

    protected function setContactPhone(string $contactPhone): void
    {
        $this->contactPhone = $contactPhone;
    }

    public function getContactEmail(): string
    {
        return $this->contactEmail;
    }

    protected function setContactEmail(string $contactEmail): void
    {
        $this->contactEmail = $contactEmail;
    }

    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('companies.logo.upload');
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (array_keys($this->rules()) as $field) {
            $value = $this->input($field);
            if ($this->exists($field) && is_string($value)) {
                $normalized[$field] = trim($value);
            }
        }

        foreach (['incorporation_country', 'country', 'region', 'tax_type'] as $field) {
            if (isset($normalized[$field])) {
                $normalized[$field] = strtoupper($normalized[$field]);
            }
        }

        if (isset($normalized['organization_type'])) {
            $normalized['organization_type'] = match (strtoupper($normalized['organization_type'])) {
                'LLC' => 'LLC', 'CORP' => 'Corp', default => $normalized['organization_type'],
            };
        }

        foreach (['phone', 'secondary_phone', 'contact_phone'] as $field) {
            if (isset($normalized[$field])) {
                $normalized[$field] = preg_replace('/[\s().-]+/u', '', $normalized[$field]);
            }
        }

        if (isset($normalized['tax_number'])) {
            $normalized['tax_number'] = app(TaxIdentity::class)->normalize($normalized['tax_number']);
        }

        $this->merge($normalized);
    }

    public function rules(): array
    {
        $phone = ['string', 'max:16', 'regex:/^\+1[2-9][0-9]{2}[2-9][0-9]{6}$/D'];

        return [
            'legal_name' => ['required', 'string', 'max:200'],
            'trade_name' => ['nullable', 'string', 'max:150'],
            'tax_type' => ['nullable', 'required_with:tax_number', Rule::in(['EIN'])],
            'tax_number' => ['nullable', 'required_with:tax_type', 'string', 'regex:/^[0-9]{2}-[0-9]{7}$/D'],
            'organization_type' => ['required', Rule::in(config('companies.organization_types'))],
            'incorporation_country' => ['required', Rule::in(config('companies.countries'))],
            'incorporation_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'country' => ['required', Rule::in(config('companies.countries'))],
            'region' => ['required', Rule::in(config('companies.us_regions'))],
            'county' => ['nullable', 'string', 'max:100'],
            'city' => ['required', 'string', 'max:100'],
            'address_line1' => ['required', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['required', 'string', 'regex:/^[0-9]{5}(-[0-9]{4})?$/D'],
            'phone' => ['required', ...$phone],
            'secondary_phone' => ['nullable', ...$phone],
            'email' => ['required', 'email:rfc', 'max:254'],
            'website' => ['nullable', 'url:http,https', 'max:2048'],
            'logo_id' => ['nullable', 'uuid'],
            'description' => ['nullable', 'string', 'max:2000', function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && $value !== strip_tags($value)) {
                    $fail('La descripción debe ser texto sin etiquetas HTML.');
                }
            }],
            'contact_first_name' => ['required', 'string', 'max:100'],
            'contact_last_name' => ['required', 'string', 'max:100'],
            'contact_position' => ['nullable', 'string', 'max:100'],
            'contact_phone' => ['required', ...$phone],
            'contact_email' => ['required', 'email:rfc', 'max:254'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (array_diff(array_keys($this->all()), array_keys($this->rules())) as $field) {
                $validator->errors()->add($field, 'Este campo no se admite en el alta de compañías.');
            }

            if (! Str::isUuid((string) $this->header('Idempotency-Key'))) {
                $validator->errors()->add('Idempotency-Key', 'Debe enviar Idempotency-Key con un UUID válido.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'required' => 'El campo :attribute es obligatorio.',
            'required_with' => 'El campo :attribute debe acompañar a la identificación fiscal.',
            'string' => 'El campo :attribute debe ser texto.',
            'max' => 'El campo :attribute supera la longitud máxima permitida.',
            'in' => 'El valor de :attribute no está habilitado para este registro.',
            'regex' => 'El formato de :attribute no es válido.',
            'email' => 'El campo :attribute debe ser un correo electrónico válido.',
            'url' => 'El sitio web debe ser una URL HTTP o HTTPS válida.',
            'uuid' => 'El campo :attribute debe contener un UUID válido.',
            'date_format' => 'La fecha debe tener el formato AAAA-MM-DD.',
            'before_or_equal' => 'La fecha de constitución no puede estar en el futuro.',
        ];
    }
}
