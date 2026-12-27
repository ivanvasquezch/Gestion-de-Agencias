<?php

namespace App\Domain\Companies;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class CompanyTransitionRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = match ($this->route()?->getName()) {
            'companies.activateCompany' => 'companies.activate',
            'companies.reactivateCompany' => 'companies.reactivate',
            'companies.reinstateCompany' => 'companies.reinstate',
            default => null,
        };

        return $ability !== null && Gate::forUser($this->user())->allows($ability);
    }

    public function rules(): array
    {
        return [];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (array_keys($this->all()) as $field) {
                $validator->errors()->add($field, 'Esta operación no admite campos en el cuerpo.');
            }

            if (! Str::isUuid((string) $this->header('Idempotency-Key'))) {
                $validator->errors()->add('Idempotency-Key', 'Debe enviar Idempotency-Key con un UUID válido.');
            }
        });
    }
}
