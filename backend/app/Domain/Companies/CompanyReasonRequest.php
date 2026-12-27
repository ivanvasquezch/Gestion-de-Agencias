<?php

namespace App\Domain\Companies;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class CompanyReasonRequest extends FormRequest
{
    public function authorize(): bool
    {
        $ability = match ($this->route()?->getName()) {
            'companies.suspendCompany' => 'companies.suspend',
            'companies.deactivateCompany' => 'companies.deactivate',
            default => null,
        };

        return $ability !== null && Gate::forUser($this->user())->allows($ability);
    }

    protected function prepareForValidation(): void
    {
        $reason = $this->input('reason');
        if ($this->exists('reason') && is_string($reason)) {
            $this->merge(['reason' => trim($reason)]);
        }
    }

    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:1', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach (array_diff(array_keys($this->all()), ['reason']) as $field) {
                $validator->errors()->add($field, 'Este campo no se admite en esta operación.');
            }

            if (! Str::isUuid((string) $this->header('Idempotency-Key'))) {
                $validator->errors()->add('Idempotency-Key', 'Debe enviar Idempotency-Key con un UUID válido.');
            }
        });
    }

    public function messages(): array
    {
        return [
            'reason.required' => 'El motivo es obligatorio.',
            'reason.string' => 'El motivo debe ser texto.',
            'reason.min' => 'El motivo no puede estar vacío.',
            'reason.max' => 'El motivo supera la longitud máxima de 500 caracteres.',
        ];
    }
}
