<?php

namespace App\Domain\Identity;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class IdentityErrorResponse
{
    public static function render(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('login', 'logout', 'api/v1/user')) {
            return null;
        }

        $status = match (true) {
            $exception instanceof ValidationException => 422,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof QueryException => 503,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };
        $code = match ($status) {
            401 => 'UNAUTHENTICATED', 403 => 'FORBIDDEN', 405 => 'METHOD_NOT_ALLOWED', 419 => 'CSRF_MISMATCH',
            422 => 'VALIDATION_ERROR', 429 => 'TOO_MANY_REQUESTS', 503 => 'SERVICE_UNAVAILABLE', default => 'INTERNAL_ERROR',
        };
        $message = match ($status) {
            401 => 'Debe iniciar sesión.', 403 => 'La cuenta no está habilitada.',
            405 => 'Esta operación requiere el método HTTP indicado en Allow.',
            419 => 'La sesión ha caducado. Actualice la protección CSRF.',
            422 => 'Revise las credenciales indicadas.', 429 => 'Demasiados intentos. Espere antes de volver a intentarlo.',
            503 => 'El servicio no está disponible temporalmente.', default => 'No se pudo completar la operación.',
        };
        $traceId = $request->attributes->get('trace_id') ?? (string) Str::uuid();
        $body = ['code' => $code, 'message' => $message, 'trace_id' => $traceId];
        if ($exception instanceof ValidationException) {
            $body['errors'] = $exception->errors();
        }
        Log::notice('identity_request_rejected', ['route' => $request->route()?->getName(), 'status' => $status, 'code' => $code, 'trace_id' => $traceId]);
        $response = response()->json($body, $status)->header('Cache-Control', 'no-store, private')->header('X-Trace-Id', $traceId);
        if (in_array($status, [405, 429], true) && $exception instanceof HttpExceptionInterface) {
            $response->withHeaders($exception->getHeaders());
        }

        return $response;
    }
}
