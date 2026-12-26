<?php

namespace App\Support\Companies;

use App\Models\Company;
use App\Models\User;

class CompanyNameMatcher
{
    public function warnings(array $payload, User $actor): array
    {
        $names = array_filter([$payload['legal_name'], $payload['trade_name']]);
        $coincidence = Company::query()->visibleTo($actor)->where(function ($query) use ($names): void {
            foreach ($names as $name) {
                $prefix = addcslashes(mb_substr($name, 0, max(3, (int) floor(mb_strlen($name) * 0.8))), '\\%_');
                $query->orWhere('legal_name', 'like', $prefix.'%')->orWhere('trade_name', 'like', $prefix.'%');
            }
        })->exists();

        return $coincidence ? ['Existe una posible coincidencia de nombre; revise los datos.'] : [];
    }
}
