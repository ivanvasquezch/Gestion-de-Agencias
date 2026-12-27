<?php

declare(strict_types=1);
use App\Domain\Companies\RegisterCompanyRequest;
use App\Exceptions\CompanyOperationException;
use App\Models\User;
use App\Services\Companies\CompanyService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Str;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $connection = config('database.connections.'.config('database.default'));
    if (! $app->environment('testing') || config('database.default') !== 'mariadb'
        || $connection['database'] !== 'ga_pruebas' || $connection['username'] !== 'ga_test'
        || $connection['host'] !== '127.0.0.1' || (int) $connection['port'] !== 3307) {
        throw new LogicException('Destino de pruebas no permitido.');
    }
    $actor = User::query()->findOrFail($argv[1]);
    $payload = json_decode($argv[3], true, flags: JSON_THROW_ON_ERROR);
    file_put_contents($argv[5], 'ready');
    $deadline = microtime(true) + 20;
    while (! is_file($argv[4])) {
        if (microtime(true) > $deadline) {
            throw new RuntimeException('Tiempo de sincronizacion agotado.');
        }
        usleep(10000);
    }
    $request = RegisterCompanyRequest::fromPayload($payload, $actor, $argv[2]);
    $result = app(CompanyService::class)->registerCompany($actor, $request, $argv[2], (string) Str::uuid());
    echo json_encode(['status' => 201, 'body' => $result->snapshot()], JSON_THROW_ON_ERROR);
} catch (CompanyOperationException $exception) {
    echo json_encode(['status' => $exception->status, 'code' => $exception->errorCode], JSON_THROW_ON_ERROR);
} catch (Throwable $exception) {
    echo json_encode(['status' => 500, 'error_type' => get_class($exception)], JSON_THROW_ON_ERROR);
    exit(1);
}
