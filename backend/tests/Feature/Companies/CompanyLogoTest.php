<?php

namespace Tests\Feature\Companies;

use App\Models\Company;
use App\Models\User;
use App\Support\Companies\CompanyAudit;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CompanyLogoTest extends TestCase
{
    use LazilyRefreshDatabase;

    private const URL = '/api/v1/company-logos';

    private function upload(string $id, UploadedFile $file, ?string $key = null): TestResponse
    {
        return $this->post(self::URL, ['file' => $file, 'company_id' => $id], [
            'Idempotency-Key' => $key ?? (string) Str::uuid(), 'Accept' => 'application/json',
        ]);
    }

    private function setupCompany(): Company
    {
        Storage::fake('local');
        $this->actingAs(User::factory()->create(['is_superadmin' => true]));

        return Company::factory()->create();
    }

    public function test_logo_upload_is_private_audited_and_idempotent(): void
    {
        $company = $this->setupCompany();
        $file = UploadedFile::fake()->image('demo.png');
        $key = (string) Str::uuid();
        $response = $this->upload($company->id, $file, $key)->assertCreated()
            ->assertHeader('ETag', '"2"')->assertHeader('X-Api-Id', 'API-01.01.01-011')
            ->assertJsonPath('company_id', $company->id)->assertJsonPath('version', 2);
        $logo = DB::table('logo_uploads')->sole();
        $this->assertNotNull($logo->claimed_at);
        $this->assertSame($logo->id, $response->json('logo_id'));
        $this->assertSame($logo->id, $company->fresh()->logo_id);
        Storage::disk('local')->assertExists($logo->object_key);
        $this->upload($company->id, $file, $key)->assertCreated()->assertExactJson($response->json());
        $this->upload($company->id, UploadedFile::fake()->image('different.jpg'), $key)
            ->assertConflict()->assertJsonPath('code', 'IDEMPOTENCY_CONFLICT');
        $this->upload($company->id, $file)->assertConflict()->assertJsonPath('code', 'LOGO_CONFLICT');
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertDatabaseHas('audit_events', ['company_id' => $company->id, 'operation' => 'API-01.01.01-011']);
        $this->assertDatabaseCount('api_requests', 1);
        $this->assertDatabaseCount('logo_uploads', 1);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_logo_read_is_private_and_bound_to_the_visible_company(): void
    {
        $company = $this->setupCompany();
        $logo = '/api/v1/companies/'.$company->id.'/logo';
        $this->getJson($logo)->assertNotFound();
        $file = UploadedFile::fake()->image('marca.png');
        $this->upload($company->id, $file)->assertCreated();
        $member = User::factory()->create();
        $this->actingAs($member);
        $this->getJson($logo)->assertNotFound();
        DB::table('company_users')->insert([
            'company_id' => $company->id, 'user_id' => $member->id, 'role_code' => 'admin', 'enabled' => true,
        ]);
        $this->getJson($logo)->assertOk()->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Api-Id', 'API-01.01.01-012')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertContent($file->get());
        $this->assertDatabaseHas('audit_events', [
            'company_id' => $company->id, 'actor_id' => $member->id, 'operation' => 'API-01.01.01-012',
        ]);
        Storage::disk('local')->delete(DB::table('logo_uploads')->sole()->object_key);
        $this->getJson($logo)->assertNotFound();
    }

    public function test_logo_requires_authentication(): void
    {
        $this->getJson('/api/v1/companies/'.Str::uuid().'/logo')->assertUnauthorized();
    }

    public function test_company_and_permission_are_required_before_persistence(): void
    {
        $company = $this->setupCompany();
        $file = UploadedFile::fake()->image('demo.jpg');
        $this->post(self::URL, ['file' => $file], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['company_id', 'Idempotency-Key']);
        $this->upload((string) Str::uuid(), $file)->assertNotFound();
        $this->actingAs(User::factory()->create());
        $this->upload($company->id, $file)->assertForbidden();
        $this->assertDatabaseCount('logo_uploads', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_invalid_content_and_oversized_files_are_rejected(): void
    {
        $company = $this->setupCompany();
        $this->upload($company->id, UploadedFile::fake()->createWithContent('fake.png', 'text'))->assertStatus(415);
        $this->upload($company->id, UploadedFile::fake()->image('big.png')->size(5121))->assertStatus(413);
        $this->assertDatabaseCount('logo_uploads', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_logo_failure_never_rolls_back_the_existing_company(): void
    {
        $company = $this->setupCompany();
        $this->mock(CompanyAudit::class, function ($mock): void {
            $mock->shouldReceive('record')->once()->andThrow(new \RuntimeException('test'));
        });
        $this->upload($company->id, UploadedFile::fake()->image('demo.jpg'))->assertStatus(500);
        $this->assertDatabaseHas('companies', ['id' => $company->id, 'version' => 1, 'logo_id' => null]);
        $this->assertDatabaseCount('logo_uploads', 0);
        $this->assertDatabaseCount('api_requests', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }
}
