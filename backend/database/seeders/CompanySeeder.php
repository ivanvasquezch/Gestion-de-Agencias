<?php

namespace Database\Seeders;

use App\Domain\Companies\RegisterCompanyRequest;
use App\Models\User;
use App\Services\Companies\CompanyService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CompanySeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }
        $actor = User::query()->where('enabled', true)->where('is_superadmin', true)->first();
        if ($actor === null) {
            $this->command?->warn('Se necesita un superadministrador local existente antes de crear compañías de ejemplo.');

            return;
        }
        $example = json_decode(file_get_contents(base_path('../contratos/alta-ejemplo.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ([1, 2] as $number) {
            $payload = array_replace($example, [
                'legal_name' => 'Compañía de ejemplo '.$number,
                'tax_type' => null, 'tax_number' => null,
            ]);
            $key = (string) Str::uuid();
            $request = RegisterCompanyRequest::fromPayload($payload, $actor, $key);
            app(CompanyService::class)->registerCompany($actor, $request, $key, (string) Str::uuid());
        }
    }
}
