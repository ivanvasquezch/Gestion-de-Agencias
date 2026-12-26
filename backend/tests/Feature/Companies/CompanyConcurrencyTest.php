<?php

namespace Tests\Feature\Companies;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

#[Group('CA-053')]
class CompanyConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    public function test_concurrent_duplicate_tax_identity_creates_one_company(): void
    {
        $first = User::factory()->create(['is_superadmin' => true]);
        $second = User::factory()->create(['is_superadmin' => true]);

        $results = $this->runConcurrently($first, $second, false, false);

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([201, 409], $statuses);
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertDatabaseCount('api_requests', 1);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 2]);
    }

    public function test_concurrent_distinct_registrations_get_distinct_codes(): void
    {
        $first = User::factory()->create(['is_superadmin' => true]);
        $second = User::factory()->create(['is_superadmin' => true]);

        $results = $this->runConcurrently($first, $second, false, true);

        $this->assertSame([201, 201], array_column($results, 'status'));
        $this->assertSame(['COM-000001', 'COM-000002'], DB::table('companies')->orderBy('code')->pluck('code')->all());
        $this->assertDatabaseCount('audit_events', 2);
        $this->assertDatabaseHas('company_sequences', ['sequence_name' => 'companies', 'next_value' => 3]);
    }

    public function test_simultaneous_retries_return_the_same_company(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);

        $results = $this->runConcurrently($actor, $actor, true, false);

        $this->assertSame([201, 201], array_column($results, 'status'));
        $this->assertSame($results[0]['body'], $results[1]['body']);
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('audit_events', 1);
        $this->assertDatabaseCount('api_requests', 1);
    }

    public function test_simultaneous_different_payloads_cannot_share_a_request_key(): void
    {
        $actor = User::factory()->create(['is_superadmin' => true]);

        $results = $this->runConcurrently($actor, $actor, true, true);

        $statuses = array_column($results, 'status');
        sort($statuses);
        $this->assertSame([201, 409], $statuses);
        $this->assertDatabaseCount('companies', 1);
        $this->assertDatabaseCount('api_requests', 1);
    }

    private function runConcurrently(User $first, User $second, bool $sameKey, bool $differentPayload): array
    {
        $directory = sys_get_temp_dir().'/ga-company-'.Str::uuid();
        if (! mkdir($directory, 0700)) {
            throw new RuntimeException('No se pudo crear la barrera de pruebas.');
        }
        $release = $directory.'/release';
        $readyPaths = [$directory.'/ready-0', $directory.'/ready-1'];
        $payload = json_decode(file_get_contents(base_path('../contratos/alta-ejemplo.json')), true, flags: JSON_THROW_ON_ERROR);
        $secondPayload = $differentPayload ? array_replace($payload, ['tax_number' => '00-0000002', 'legal_name' => 'Other demo LLC']) : $payload;
        $key = (string) Str::uuid();
        $processes = [];

        try {
            foreach ([[$first, $key, $payload], [$second, $sameKey ? $key : (string) Str::uuid(), $secondPayload]] as $index => [$actor, $requestKey, $data]) {
                $process = new Process([
                    PHP_BINARY, '-d', 'xdebug.mode=off', base_path('tests/Fixtures/register_company_worker.php'),
                    $actor->id, $requestKey, json_encode($data, JSON_THROW_ON_ERROR), $release, $readyPaths[$index],
                ], base_path(), [
                    'APP_ENV' => 'testing', 'DB_CONNECTION' => 'mariadb', 'DB_HOST' => '127.0.0.1', 'DB_PORT' => '3307',
                    'DB_DATABASE' => 'ga_pruebas', 'DB_USERNAME' => 'ga_test', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
                ]);
                $process->setTimeout(40);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 20;
            while (! is_file($readyPaths[0]) || ! is_file($readyPaths[1])) {
                foreach ($processes as $process) {
                    if (! $process->isRunning()) {
                        throw new RuntimeException('El proceso de prueba terminó antes de sincronizarse: '.$process->getOutput().$process->getErrorOutput());
                    }
                }
                if (microtime(true) > $deadline) {
                    throw new RuntimeException('No se pudieron sincronizar ambas solicitudes.');
                }
                usleep(10000);
            }
            file_put_contents($release, 'go');
            $results = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), $process->getOutput().$process->getErrorOutput());
                $results[] = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
            }

            return $results;
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop(1);
                }
            }
            foreach ([$release, ...$readyPaths] as $path) {
                if (is_file($path)) {
                    unlink($path);
                }
            }
            rmdir($directory);
        }
    }
}
