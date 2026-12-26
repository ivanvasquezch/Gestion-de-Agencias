<?php

namespace App\Support\Common;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AuditManager
{
    public function record(string $actorId, string $companyId, string $operation, string $traceId, ?array $after = null): string
    {
        $id = (string) Str::uuid();

        DB::table('audit_events')->insert([
            'id' => $id, 'company_id' => $companyId, 'actor_id' => $actorId,
            'operation' => $operation, 'result' => 'success', 'trace_id' => $traceId,
            'occurred_at' => now()->format('Y-m-d H:i:s.u'),
            'protected_changes' => $after === null ? null : json_encode([
                'before' => null, 'after' => Crypt::encryptString(json_encode($after, JSON_THROW_ON_ERROR)),
            ], JSON_THROW_ON_ERROR),
        ]);

        return $id;
    }

    public function snapshot(string $auditId, string $actorId, string $companyId, string $operation): ?array
    {
        $audit = DB::table('audit_events')->where('id', $auditId)->where('actor_id', $actorId)
            ->where('company_id', $companyId)->where('operation', $operation)->first();

        if ($audit === null || $audit->protected_changes === null) {
            return null;
        }

        $changes = json_decode($audit->protected_changes, true, flags: JSON_THROW_ON_ERROR);

        return json_decode(Crypt::decryptString($changes['after']), true, flags: JSON_THROW_ON_ERROR);
    }
}
