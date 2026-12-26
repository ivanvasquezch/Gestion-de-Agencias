<?php

namespace App\Support\Common;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

class IdempotencyManager
{
    public function fingerprint(string $method, string $path, array $payload): string
    {
        ksort($payload);

        return hash('sha256', json_encode([$method, $path, $payload], JSON_THROW_ON_ERROR));
    }

    /** El servicio bloquea primero al actor para serializar también las claves nuevas. */
    public function findForUpdate(string $actorId, string $key, string $fingerprint): ?object
    {
        $this->requireTransaction();
        $previous = DB::table('api_requests')->where('actor_id', $actorId)
            ->where('request_key', strtolower($key))->lockForUpdate()->first();

        if ($previous === null) {
            return null;
        }
        if (! hash_equals($previous->request_hash, $fingerprint)) {
            throw new IdempotencyException('IDEMPOTENCY_CONFLICT', 'La clave ya se utilizó para otra solicitud.');
        }
        if (Carbon::parse($previous->expires_at, 'UTC')->isPast()) {
            throw new IdempotencyException('IDEMPOTENCY_EXPIRED', 'La clave de la solicitud ha caducado; utilice una nueva.');
        }

        return $previous;
    }

    public function remember(
        string $actorId,
        string $key,
        string $fingerprint,
        ?string $companyId,
        int $status,
        string $resultRef,
        int $hours,
    ): void {
        $this->requireTransaction();
        DB::table('api_requests')->insert([
            'actor_id' => $actorId, 'request_key' => strtolower($key), 'request_hash' => $fingerprint,
            'company_id' => $companyId, 'http_status' => $status, 'result_ref' => $resultRef,
            'expires_at' => now()->addHours($hours)->format('Y-m-d H:i:s.u'),
        ]);
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('La idempotencia requiere una transacción activa.');
        }
    }
}
