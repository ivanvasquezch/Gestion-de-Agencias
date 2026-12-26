<?php

namespace App\Domain\Companies;

use App\Exceptions\CompanyOperationException;
use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

class UploadCompanyLogoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('uploadCompanyLogo', Company::class);
    }

    public function rules(): array
    {
        $file = $this->file('file');
        if ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            throw new CompanyOperationException('LOGO_TOO_LARGE', 'El logotipo supera los 5 MiB.', 413);
        }

        if ($file instanceof UploadedFile && $file->isValid()) {
            $extension = strtolower($file->getClientOriginalExtension());
            $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'webp' => 'image/webp'][$extension] ?? null;
            if (! $mime || $mime !== $file->getMimeType()) {
                throw new CompanyOperationException('INVALID_LOGO_TYPE', 'La extensión debe coincidir con una imagen PNG, JPEG o WebP.', 415);
            }
        }

        return ['company_id' => ['required', 'uuid'], 'file' => ['required', 'file']];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! Str::isUuid((string) $this->header('Idempotency-Key'))) {
                $validator->errors()->add('Idempotency-Key', 'Se requiere una clave UUID.');
            }
            foreach (array_diff(array_keys($this->all()), ['file', 'company_id']) as $field) {
                $validator->errors()->add($field, 'Este campo no se admite en la carga.');
            }
        });
    }
}
