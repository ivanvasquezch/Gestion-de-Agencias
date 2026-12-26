<?php

namespace App\Domain\Companies;

use App\Models\Company;
use App\Support\Companies\TaxIdentity;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RegisterCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('create', Company::class);
    }

    protected function prepareForValidation(): void
    {
        $normalized = [];

        foreach (Company::INPUT_FIELDS as $field) {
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
            foreach (array_diff(array_keys($this->all()), Company::INPUT_FIELDS) as $field) {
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
