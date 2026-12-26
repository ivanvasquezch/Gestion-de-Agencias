<?php

namespace App\Domain\Companies;

use App\Exceptions\CompanyOperationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class CompanyErrorResponse
{
    public static function render(Throwable $exception, Request $request): ?JsonResponse
    {
        if (! $request->is('api/v1/companies', 'api/v1/companies/*', 'api/v1/company-logos')) {
            return null;
        }

        $status = match (true) {
            $exception instanceof CompanyOperationException => $exception->status,
            $exception instanceof ValidationException => 422,
            $exception instanceof AuthenticationException => 401,
            $exception instanceof AuthorizationException => $exception->status() ?? 403,
            $exception instanceof ModelNotFoundException => 404,
            $exception instanceof QueryException => 503,
            $exception instanceof HttpExceptionInterface => $exception->getStatusCode(),
            default => 500,
        };
        $code = $exception instanceof CompanyOperationException ? $exception->errorCode : match ($status) {
            401 => 'UNAUTHENTICATED', 403 => 'FORBIDDEN', 404 => 'NOT_FOUND', 405 => 'METHOD_NOT_ALLOWED',
            413 => 'LOGO_TOO_LARGE', 415 => 'INVALID_LOGO_TYPE',
            419 => 'CSRF_MISMATCH', 422 => 'VALIDATION_ERROR', 429 => 'TOO_MANY_REQUESTS',
            503 => 'SERVICE_UNAVAILABLE', default => 'INTERNAL_ERROR',
        };
        $message = $exception instanceof CompanyOperationException ? $exception->getMessage() : match ($status) {
            401 => 'Debe iniciar sesión.', 403 => 'No tiene permiso para realizar esta operación.',
            404 => 'No se encontró el recurso.', 405 => 'Esta operación no está disponible.',
            413 => 'El archivo supera el tamaño permitido.', 415 => 'Formato no admitido.',
            419 => 'La sesión ha caducado.', 422 => 'Revise los campos indicados.',
            429 => 'Se alcanzó el límite de solicitudes.', 503 => 'El servicio no está disponible temporalmente.',
            default => 'No se pudo completar la operación.',
        };
        $traceId = $request->attributes->get('trace_id') ?? (string) Str::uuid();
        $body = ['code' => $code, 'message' => $message, 'trace_id' => $traceId];
        if ($exception instanceof ValidationException) {
            $body['errors'] = $exception->errors();
        }

        Log::notice('company_request_rejected', [
            'trace_id' => $traceId, 'route' => $request->route()?->getName(),
            'status' => $status, 'code' => $code,
        ]);

        return response()->json($body, $status)->header('X-Trace-Id', $traceId);
    }
}
