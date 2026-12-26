<?php

use App\Domain\Companies\CompanyErrorResponse;
use App\Domain\Identity\IdentityErrorResponse;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->report(function (QueryException $exception): void {
            Log::error('database_operation_failed', [
                'sqlstate' => $exception->errorInfo[0] ?? null,
                'driver_code' => $exception->errorInfo[1] ?? null,
                'trace_id' => request()->attributes->get('trace_id'),
            ]);
        })->stop();
        $exceptions->render(fn (Throwable $exception, Request $request) => CompanyErrorResponse::render($exception, $request));
        $exceptions->render(fn (Throwable $exception, Request $request) => IdentityErrorResponse::render($exception, $request));
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'login', 'logout') || $request->expectsJson(),
        );
    })->create();
