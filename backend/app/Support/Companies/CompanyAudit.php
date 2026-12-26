<?php

namespace App\Support\Companies;

use App\Exceptions\CompanyOperationException;
use App\Models\Company;
use App\Models\User;
use App\Support\Common\AuditManager;

class CompanyAudit
{
    public const REGISTRATION = 'API-01.01.01-001';

    public function __construct(private AuditManager $audit) {}

    public function record(User $actor, Company $company, string $operation, string $traceId, ?array $after = null): string
    {
        return $this->audit->record($actor->id, $company->id, $operation, $traceId, $after);
    }

    public function replay(string $auditId, User $actor, Company $company, string $operation = self::REGISTRATION): array
    {
        return $this->audit->snapshot($auditId, $actor->id, $company->id, $operation)
            ?? throw new CompanyOperationException('REPLAY_UNAVAILABLE', 'No se pudo recuperar el resultado de la solicitud.', 503);
    }
}
