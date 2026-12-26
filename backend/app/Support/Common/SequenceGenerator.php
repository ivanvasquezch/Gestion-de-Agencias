<?php

namespace App\Support\Common;

use Illuminate\Support\Facades\DB;
use LogicException;

class SequenceGenerator
{
    public function generate(string $name): ?string
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('Se requiere una transacción para reservar un consecutivo.');
        }

        $settings = config('sequences')[$name] ?? null;
        if ($settings === null) {
            return null;
        }

        $query = DB::table($settings['table'])->where('sequence_name', $name);
        $sequence = $query->lockForUpdate()->first();
        if ($sequence === null || (int) $sequence->next_value < 1 || (int) $sequence->next_value > $settings['maximum']) {
            return null;
        }

        $query->increment('next_value');

        return $settings['prefix'].str_pad((string) $sequence->next_value, $settings['width'], '0', STR_PAD_LEFT);
    }
}
