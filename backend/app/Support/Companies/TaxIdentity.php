<?php

namespace App\Support\Companies;

use App\Exceptions\CompanyOperationException;

class TaxIdentity
{
    public function normalize(string $number): string
    {
        $digits = preg_replace('/[\s-]+/u', '', $number);

        return preg_match('/^[0-9]{9}$/D', $digits) === 1
            ? substr($digits, 0, 2).'-'.substr($digits, 2)
            : $number;
    }

    public function key(string $country, string $type, string $number): string
    {
        $secret = config('companies.tax_hash_key');

        if (! is_string($secret) || strlen($secret) < 32) {
            throw new CompanyOperationException('TAX_SERVICE_UNAVAILABLE', 'La validación fiscal no está disponible.', 503);
        }

        return hash_hmac('sha256', json_encode([$country, $type, $this->normalize($number)], JSON_THROW_ON_ERROR), $secret);
    }
}
