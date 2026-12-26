<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\User;
use App\Support\Common\AuditManager;
use App\Support\Common\IdempotencyManager;
use App\Support\Common\SequenceGenerator;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class CompanySupportTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_fingerprint_preserves_previous_format_and_separates_operations(): void
    {
        $manager = app(IdempotencyManager::class);
        $data = ['region' => 'GA', 'country' => 'US'];
        $path = '/api/v1/companies';
        $key = $manager->fingerprint('POST', $path, $data);

        $this->assertSame(hash('sha256', json_encode(['POST', $path, ['country' => 'US', 'region' => 'GA']], JSON_THROW_ON_ERROR)), $key);
        $this->assertNotSame($key, $manager->fingerprint('PATCH', $path, $data));
        $this->assertNotSame($key, $manager->fingerprint('POST', '/api/v1/other', $data));
    }

    public function test_sequence_configuration_controls_prefix_and_rejects_exhausted_ranges(): void
    {
        $generator = app(SequenceGenerator::class);
        DB::table('company_sequences')->insert(['sequence_name' => 'demo', 'next_value' => 9]);
        config(['sequences.demo' => ['table' => 'company_sequences', 'prefix' => 'X-', 'width' => 3, 'maximum' => 9]]);

        $this->assertSame('X-009', $generator->generate('demo'));
        $this->assertNull($generator->generate('demo'));
        $this->assertNull($generator->generate('missing'));
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'demo', 'next_value' => 10]);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 1]);
    }

    public function test_snapshot_requires_the_original_actor_company_and_operation(): void
    {
        $actor = User::factory()->create();
        $company = Company::factory()->create(['created_by' => $actor->id]);
        $audit = app(AuditManager::class);
        $data = ['value' => 'demo'];
        $id = $audit->record($actor->id, $company->id, 'TEST', (string) Str::uuid(), $data);

        $this->assertSame($data, $audit->snapshot($id, $actor->id, $company->id, 'TEST'));
        $this->assertNull($audit->snapshot($id, (string) Str::uuid(), $company->id, 'TEST'));
        $this->assertNull($audit->snapshot($id, $actor->id, (string) Str::uuid(), 'TEST'));
        $this->assertNull($audit->snapshot($id, $actor->id, $company->id, 'OTHER'));
    }
}
