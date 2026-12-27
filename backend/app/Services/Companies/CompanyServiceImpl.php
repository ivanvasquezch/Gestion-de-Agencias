<?php

namespace App\Services\Companies;

use App\Domain\Companies\CompanyTransitionResponse;
use App\Domain\Companies\GetCompanyLogoResponse;
use App\Domain\Companies\GetCompanyResponse;
use App\Domain\Companies\RegisterCompanyRequest;
use App\Domain\Companies\RegisterCompanyResponse;
use App\Domain\Companies\SearchCompaniesRequest;
use App\Domain\Companies\SearchCompaniesResponse;
use App\Domain\Companies\UploadCompanyLogoResponse;
use App\Exceptions\CompanyOperationException;
use App\Models\Company;
use App\Models\User;
use App\Support\Common\IdempotencyException;
use App\Support\Common\IdempotencyManager;
use App\Support\Common\SequenceGenerator;
use App\Support\Companies\CompanyAudit;
use App\Support\Companies\CompanyLogoManager;
use App\Support\Companies\CompanyMapper;
use App\Support\Companies\CompanyNameMatcher;
use App\Support\Companies\TaxIdentity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CompanyServiceImpl implements CompanyService
{
    public function __construct(
        private CompanyAudit $audit,
        private CompanyMapper $mapper,
        private TaxIdentity $taxIdentity,
        private IdempotencyManager $idempotency,
        private SequenceGenerator $sequenceGenerator,
        private CompanyNameMatcher $nameMatcher,
        private CompanyLogoManager $logoManager,
    ) {}

    public function registerCompany(User $actor, RegisterCompanyRequest $request, string $requestKey, string $traceId): RegisterCompanyResponse
    {
        $payload = $request->companyFields();
        if ($payload['tax_number'] !== null) {
            $payload['tax_number'] = $this->taxIdentity->normalize($payload['tax_number']);
        }
        $fingerprint = $this->idempotency->fingerprint('POST', '/api/v1/companies', $payload);

        try {
            return DB::transaction(function () use ($actor, $payload, $requestKey, $fingerprint, $traceId): RegisterCompanyResponse {
                $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('companies.create');

                $previous = $this->idempotency->findForUpdate($actor->id, $requestKey, $fingerprint);
                if ($previous !== null) {
                    $company = Company::query()->visibleTo($actor)->whereKey($previous->company_id)->firstOrFail();

                    return RegisterCompanyResponse::fromSnapshot($this->audit->replay($previous->result_ref, $actor, $company));
                }

                $taxKey = $payload['tax_number'] === null ? null : $this->taxIdentity->key(
                    $payload['incorporation_country'], $payload['tax_type'], $payload['tax_number'],
                );
                $logo = $this->logoManager->lockLogo($payload['logo_id'], $actor);
                $code = $this->sequenceGenerator->generate('companies')
                    ?? throw new CompanyOperationException('SEQUENCE_UNAVAILABLE', 'No se pudo asignar un código de compañía.', 503);

                $warnings = $this->nameMatcher->warnings($payload, $actor);
                $company = Company::forceCreate(array_merge($payload, [
                    'code' => $code, 'tax_key' => $taxKey, 'status' => 'PENDING', 'version' => 1,
                    'created_by' => $actor->id, 'updated_by' => $actor->id,
                ]));
                DB::table('company_transitions')->insert([
                    'id' => (string) Str::uuid(), 'company_id' => $company->id, 'actor_id' => $actor->id,
                    'previous_status' => null, 'next_status' => $company->status, 'reason' => null,
                    'occurred_at' => now()->format('Y-m-d H:i:s.u'),
                ]);
                if ($logo !== null) {
                    $this->logoManager->claim($logo->id);
                }
                $result = new RegisterCompanyResponse($this->mapper->details($company->fresh()), $warnings);
                $auditId = $this->audit->record($actor, $company, CompanyAudit::REGISTRATION, $traceId, $result->snapshot());
                $this->idempotency->remember(
                    $actor->id, $requestKey, $fingerprint, $company->id, 201, $auditId, config('companies.idempotency_hours'),
                );

                return $result;
            }, 3);
        } catch (IdempotencyException $exception) {
            throw new CompanyOperationException($exception->errorCode, $exception->getMessage(), 409);
        } catch (QueryException $exception) {
            if (($exception->errorInfo[1] ?? null) === 1062 && str_contains($exception->getMessage(), 'uq_tax_key')) {
                throw new CompanyOperationException('DUPLICATE_TAX_IDENTITY', 'No se puede registrar esa identificación fiscal.', 409);
            }

            throw $exception;
        }
    }

    public function searchCompanies(User $actor, SearchCompaniesRequest $searchCompaniesRequest, string $traceId): SearchCompaniesResponse
    {
        Gate::forUser($actor)->authorize('companies.list');

        $query = Company::query()->visibleTo($actor);
        if ($searchCompaniesRequest->getCountry() !== null) {
            $query->where('country', $searchCompaniesRequest->getCountry());
        }
        if ($searchCompaniesRequest->getStatus() !== null) {
            $query->where('status', $searchCompaniesRequest->getStatus());
        }

        $term = $searchCompaniesRequest->getQ();
        if ($term !== null && $term !== '') {
            $pattern = '%'.addcslashes($term, '\\%_').'%';
            $query->where(function (Builder $search) use ($pattern, $term): void {
                $search->where('code', 'like', $pattern)->orWhere('legal_name', 'like', $pattern)
                    ->orWhere('trade_name', 'like', $pattern);
                $normalizedTax = $this->taxIdentity->normalize($term);
                if (preg_match('/^[0-9]{2}-[0-9]{7}$/D', $normalizedTax) === 1) {
                    $search->orWhere('tax_key', $this->taxIdentity->key('US', 'EIN', $normalizedTax));
                }
            });
        }
        $page = $query->orderBy('legal_name')->orderBy('id')->paginate(
            perPage: $searchCompaniesRequest->getPerPage(),
            page: $searchCompaniesRequest->getPage(),
        );
        DB::transaction(function () use ($page, $actor, $traceId): void {
            foreach ($page->items() as $company) {
                $this->audit->record($actor, $company, 'API-01.01.01-003', $traceId);
            }
        });

        return new SearchCompaniesResponse(
            array_map($this->mapper->summary(...), $page->items()),
            $page->currentPage(), $page->perPage(), $page->total(),
        );
    }

    public function uploadCompanyLogo(User $actor, string $companyId, \SplFileInfo $file, string $requestKey, string $traceId): UploadCompanyLogoResponse
    {
        Gate::forUser($actor)->authorize('companies.logo.upload');
        $image = $this->logoManager->inspect($file);
        $fingerprint = $this->idempotency->fingerprint('POST', '/api/v1/company-logos', [
            'company_id' => strtolower($companyId), 'sha256' => hash('sha256', $image['bytes']),
        ]);
        $path = null;
        try {
            return DB::transaction(function () use ($actor, $companyId, $requestKey, $traceId, $image, $fingerprint, &$path): UploadCompanyLogoResponse {
                $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('companies.logo.upload');
                $company = Company::query()->visibleTo($actor)->whereKey($companyId)->lockForUpdate()->firstOrFail();
                $previous = $this->idempotency->findForUpdate($actor->id, $requestKey, $fingerprint);
                if ($previous !== null) {
                    return new UploadCompanyLogoResponse($this->audit->replay($previous->result_ref, $actor, $company, 'API-01.01.01-011'));
                }

                if ($company->status !== 'PENDING' || $company->logo_id !== null) {
                    throw new CompanyOperationException('LOGO_CONFLICT', 'Solo se admite el primer logotipo de una compañía pendiente.', 409);
                }
                $id = (string) Str::uuid();
                $path = 'company-logos/'.$company->id.'/'.$id.'.'.$image['ext'];
                $this->logoManager->attach($company, $actor, $id, $path, $image);
                $result = new UploadCompanyLogoResponse(['company_id' => $company->id, 'logo_id' => $id, 'version' => $company->version]);
                $auditId = $this->audit->record($actor, $company, 'API-01.01.01-011', $traceId, $result->snapshot());
                $this->idempotency->remember(
                    $actor->id, $requestKey, $fingerprint, $company->id, 201, $auditId, config('companies.idempotency_hours'),
                );

                return $result;
            });
        } catch (IdempotencyException $exception) {
            throw new CompanyOperationException($exception->errorCode, $exception->getMessage(), 409);
        } catch (\Throwable $exception) {
            if ($path !== null) {
                $this->logoManager->discard($path);
            }

            throw $exception;
        }
    }

    private function authorizedCompany(User $actor, string $companyId): Company
    {
        if (! $actor->enabled) {
            throw new AuthorizationException('La cuenta no está habilitada.');
        }
        $company = Company::query()->visibleTo($actor)->whereKey($companyId)->firstOrFail();
        Gate::forUser($actor)->authorize('companies.view', $company);

        return $company;
    }

    public function getCompanyLogo(User $actor, string $companyId, string $traceId): GetCompanyLogoResponse
    {
        $company = $this->authorizedCompany($actor, $companyId);
        $image = $this->logoManager->read($company);
        $this->audit->record($actor, $company, 'API-01.01.01-012', $traceId);

        return new GetCompanyLogoResponse($image);
    }

    public function getCompany(User $actor, string $companyId, string $traceId): GetCompanyResponse
    {
        $company = $this->authorizedCompany($actor, $companyId);
        $this->audit->record($actor, $company, 'API-01.01.01-004', $traceId);

        return new GetCompanyResponse($this->mapper->details($company));
    }

    public function activateCompany(User $actor, string $companyId, int $expectedVersion, string $requestKey, string $traceId): CompanyTransitionResponse
    {
        return $this->transitionCompany(
            actor: $actor,
            companyId: $companyId,
            expectedVersion: $expectedVersion,
            requestKey: $requestKey,
            traceId: $traceId,
            action: 'activate',
            apiId: 'API-01.01.01-006',
            ability: 'companies.activate',
            allowedFrom: ['PENDING'],
            nextStatus: 'ACTIVE',
            reason: null,
            outboxEvent: 'company.activated',
            validateRequiredFields: true,
        );
    }

    public function suspendCompany(User $actor, string $companyId, int $expectedVersion, string $reason, string $requestKey, string $traceId): CompanyTransitionResponse
    {
        return $this->transitionCompany(
            actor: $actor,
            companyId: $companyId,
            expectedVersion: $expectedVersion,
            requestKey: $requestKey,
            traceId: $traceId,
            action: 'suspend',
            apiId: 'API-01.01.01-007',
            ability: 'companies.suspend',
            allowedFrom: ['ACTIVE'],
            nextStatus: 'SUSPENDED',
            reason: trim($reason),
            outboxEvent: null,
        );
    }

    public function reactivateCompany(User $actor, string $companyId, int $expectedVersion, string $requestKey, string $traceId): CompanyTransitionResponse
    {
        return $this->transitionCompany(
            actor: $actor,
            companyId: $companyId,
            expectedVersion: $expectedVersion,
            requestKey: $requestKey,
            traceId: $traceId,
            action: 'reactivate',
            apiId: 'API-01.01.01-008',
            ability: 'companies.reactivate',
            allowedFrom: ['SUSPENDED'],
            nextStatus: 'ACTIVE',
            reason: null,
            outboxEvent: 'company.reactivated',
        );
    }

    public function deactivateCompany(User $actor, string $companyId, int $expectedVersion, string $reason, string $requestKey, string $traceId): CompanyTransitionResponse
    {
        return $this->transitionCompany(
            actor: $actor,
            companyId: $companyId,
            expectedVersion: $expectedVersion,
            requestKey: $requestKey,
            traceId: $traceId,
            action: 'deactivate',
            apiId: 'API-01.01.01-009',
            ability: 'companies.deactivate',
            allowedFrom: ['PENDING', 'ACTIVE', 'SUSPENDED'],
            nextStatus: 'INACTIVE',
            reason: trim($reason),
            outboxEvent: null,
        );
    }

    public function reinstateCompany(User $actor, string $companyId, int $expectedVersion, string $requestKey, string $traceId): CompanyTransitionResponse
    {
        return $this->transitionCompany(
            actor: $actor,
            companyId: $companyId,
            expectedVersion: $expectedVersion,
            requestKey: $requestKey,
            traceId: $traceId,
            action: 'reinstate',
            apiId: 'API-01.01.01-010',
            ability: 'companies.reinstate',
            allowedFrom: ['INACTIVE'],
            nextStatus: 'PENDING',
            reason: null,
            outboxEvent: null,
        );
    }

    /**
     * @param  list<string>  $allowedFrom
     */
    private function transitionCompany(
        User $actor,
        string $companyId,
        int $expectedVersion,
        string $requestKey,
        string $traceId,
        string $action,
        string $apiId,
        string $ability,
        array $allowedFrom,
        string $nextStatus,
        ?string $reason,
        ?string $outboxEvent,
        bool $validateRequiredFields = false,
    ): CompanyTransitionResponse {
        $fingerprint = $this->idempotency->fingerprint(
            'POST',
            '/api/v1/companies/'.strtolower($companyId).'/'.$action,
            ['expected_version' => $expectedVersion, 'reason' => $reason],
        );

        try {
            return DB::transaction(function () use (
                $actor, $companyId, $expectedVersion, $requestKey, $fingerprint, $traceId,
                $apiId, $ability, $allowedFrom, $nextStatus, $reason, $outboxEvent, $validateRequiredFields,
            ): CompanyTransitionResponse {
                $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize($ability);

                $previous = $this->idempotency->findForUpdate($actor->id, $requestKey, $fingerprint);
                if ($previous !== null) {
                    $company = Company::query()->visibleTo($actor)->whereKey($previous->company_id)->firstOrFail();

                    return CompanyTransitionResponse::fromSnapshot($this->audit->replay($previous->result_ref, $actor, $company, $apiId), $apiId);
                }

                $company = Company::query()->visibleTo($actor)->whereKey($companyId)->lockForUpdate()->firstOrFail();
                if ($company->version !== $expectedVersion) {
                    throw new CompanyOperationException(
                        'VERSION_CONFLICT',
                        'La versión de la compañía está desactualizada. Recargue la ficha.',
                        412,
                    );
                }
                if (! in_array($company->status, $allowedFrom, true)) {
                    throw new CompanyOperationException(
                        'INVALID_TRANSITION',
                        'La transición de estado solicitada no está permitida para el estado actual.',
                        409,
                    );
                }
                if ($validateRequiredFields) {
                    $required = [
                        'legal_name', 'organization_type', 'incorporation_country', 'country',
                        'city', 'address_line1', 'phone', 'email',
                        'contact_first_name', 'contact_last_name', 'contact_phone', 'contact_email',
                    ];
                    foreach ($required as $field) {
                        $value = $company->{$field};
                        if (! is_string($value) || trim($value) === '') {
                            throw new CompanyOperationException(
                                'COMPANY_INCOMPLETE',
                                'Faltan datos obligatorios de la compañía para activar.',
                                422,
                            );
                        }
                    }
                }

                $previousStatus = $company->status;
                $now = now()->format('Y-m-d H:i:s.u');
                $company->status = $nextStatus;
                $company->version = $company->version + 1;
                $company->updated_by = $actor->id;
                $company->save();

                DB::table('company_transitions')->insert([
                    'id' => (string) Str::uuid(),
                    'company_id' => $company->id,
                    'actor_id' => $actor->id,
                    'previous_status' => $previousStatus,
                    'next_status' => $nextStatus,
                    'reason' => $reason,
                    'occurred_at' => $now,
                ]);

                if ($outboxEvent !== null) {
                    DB::table('company_outbox')->insert([
                        'id' => (string) Str::uuid(),
                        'company_id' => $company->id,
                        'event_name' => $outboxEvent,
                        'company_version' => $company->version,
                        'created_at' => $now,
                    ]);
                }

                $result = new CompanyTransitionResponse($this->mapper->details($company->fresh()), $apiId);
                $auditId = $this->audit->record($actor, $company, $apiId, $traceId, $result->snapshot());
                $this->idempotency->remember(
                    $actor->id, $requestKey, $fingerprint, $company->id, 200, $auditId, config('companies.idempotency_hours'),
                );

                return $result;
            }, 3);
        } catch (IdempotencyException $exception) {
            throw new CompanyOperationException($exception->errorCode, $exception->getMessage(), 409);
        }
    }
}
