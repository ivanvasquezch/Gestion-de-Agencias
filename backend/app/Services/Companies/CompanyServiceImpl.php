<?php

namespace App\Services\Companies;

use App\Domain\Companies\CompanyDetails;
use App\Exceptions\CompanyOperationException;
use App\Models\Company;
use App\Models\User;
use App\Support\Common\IdempotencyException;
use App\Support\Common\IdempotencyManager;
use App\Support\Common\SequenceGenerator;
use App\Support\Companies\CompanyAudit;
use App\Support\Companies\CompanyLogoManager;
use App\Support\Companies\CompanyNameMatcher;
use App\Support\Companies\TaxIdentity;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CompanyServiceImpl implements CompanyService
{
    public function __construct(
        private CompanyAudit $audit,
        private TaxIdentity $taxIdentity,
        private IdempotencyManager $idempotency,
        private SequenceGenerator $sequenceGenerator,
        private CompanyNameMatcher $nameMatcher,
        private CompanyLogoManager $logoManager,
    ) {}

    public function registerCompany(User $actor, array $data, string $requestKey, string $traceId): array
    {
        $payload = array_replace(array_fill_keys(Company::INPUT_FIELDS, null), Arr::only($data, Company::INPUT_FIELDS));
        if ($payload['tax_number'] !== null) {
            $payload['tax_number'] = $this->taxIdentity->normalize($payload['tax_number']);
        }
        $fingerprint = $this->idempotency->fingerprint('POST', '/api/v1/companies', $payload);

        try {
            return DB::transaction(function () use ($actor, $payload, $requestKey, $fingerprint, $traceId): array {
                $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('create', Company::class);

                $previous = $this->idempotency->findForUpdate($actor->id, $requestKey, $fingerprint);
                if ($previous !== null) {
                    $company = Company::query()->visibleTo($actor)->whereKey($previous->company_id)->firstOrFail();

                    return $this->audit->replay($previous->result_ref, $actor, $company);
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
                $result = ['data' => CompanyDetails::fromModel($company->fresh()), 'warnings' => $warnings];
                $auditId = $this->audit->record($actor, $company, CompanyAudit::REGISTRATION, $traceId, $result);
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

    /**
     * @param  array<string, mixed>  $filters
     * @return LengthAwarePaginator<int, Company>
     */
    public function searchCompanies(User $actor, array $filters, string $traceId): LengthAwarePaginator
    {
        Gate::forUser($actor)->authorize('viewAny', Company::class);

        $query = Company::query()->visibleTo($actor);
        foreach (['country', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['q']) && $filters['q'] !== '') {
            $term = $filters['q'];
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
            perPage: (int) ($filters['per_page'] ?? 20),
            page: (int) ($filters['page'] ?? 1),
        );
        DB::transaction(function () use ($page, $actor, $traceId): void {
            foreach ($page->items() as $company) {
                $this->audit->record($actor, $company, 'API-01.01.01-003', $traceId);
            }
        });

        return $page;
    }

    public function uploadCompanyLogo(User $actor, string $companyId, \SplFileInfo $file, string $requestKey, string $traceId): array
    {
        Gate::forUser($actor)->authorize('uploadCompanyLogo', Company::class);
        $image = $this->logoManager->inspect($file);
        $fingerprint = $this->idempotency->fingerprint('POST', '/api/v1/company-logos', [
            'company_id' => strtolower($companyId), 'sha256' => hash('sha256', $image['bytes']),
        ]);
        $path = null;
        try {
            return DB::transaction(function () use ($actor, $companyId, $requestKey, $traceId, $image, $fingerprint, &$path) {
                $actor = User::query()->whereKey($actor->id)->lockForUpdate()->firstOrFail();
                Gate::forUser($actor)->authorize('uploadCompanyLogo', Company::class);
                $company = Company::query()->visibleTo($actor)->whereKey($companyId)->lockForUpdate()->firstOrFail();
                $previous = $this->idempotency->findForUpdate($actor->id, $requestKey, $fingerprint);
                if ($previous !== null) {
                    return $this->audit->replay($previous->result_ref, $actor, $company, 'API-01.01.01-011');
                }

                if ($company->status !== 'PENDING' || $company->logo_id !== null) {
                    throw new CompanyOperationException('LOGO_CONFLICT', 'Solo se admite el primer logotipo de una compañía pendiente.', 409);
                }
                $id = (string) Str::uuid();
                $path = 'company-logos/'.$company->id.'/'.$id.'.'.$image['ext'];
                $this->logoManager->attach($company, $actor, $id, $path, $image);
                $result = ['company_id' => $company->id, 'logo_id' => $id, 'version' => $company->version];
                $auditId = $this->audit->record($actor, $company, 'API-01.01.01-011', $traceId, $result);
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
        Gate::forUser($actor)->authorize('view', $company);

        return $company;
    }

    public function getCompanyLogo(User $actor, string $companyId, string $traceId): array
    {
        $company = $this->authorizedCompany($actor, $companyId);
        $image = $this->logoManager->read($company);
        $this->audit->record($actor, $company, 'API-01.01.01-012', $traceId);

        return $image;
    }

    public function getCompany(User $actor, string $companyId, string $traceId): Company
    {
        $company = $this->authorizedCompany($actor, $companyId);
        $this->audit->record($actor, $company, 'API-01.01.01-004', $traceId);

        return $company;
    }
}
