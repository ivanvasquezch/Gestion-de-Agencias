<?php

namespace App\Domain\Companies;

use App\Domain\Common\BaseRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class SearchCompaniesRequest extends BaseRequest
{
    private const DEFAULT_PAGE = 1;

    private const DEFAULT_PER_PAGE = 20;

    private ?string $q;

    private ?string $country;

    private ?string $status;

    private int $page;

    private int $perPage;

    /** @param array<string, mixed> $filters */
    public static function fromFilters(array $filters, User $actor): self
    {
        return self::validatedRequest('GET', $filters, $actor);
    }

    protected function hydrate(array $data): void
    {
        $this->setQ($data['q'] ?? null);
        $this->setCountry($data['country'] ?? null);
        $this->setStatus($data['status'] ?? null);
        $this->setPage((int) ($data['page'] ?? self::DEFAULT_PAGE));
        $this->setPerPage((int) ($data['per_page'] ?? self::DEFAULT_PER_PAGE));
    }

    public function getQ(): ?string
    {
        return $this->q;
    }

    protected function setQ(?string $q): void
    {
        $this->q = $q;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    protected function setCountry(?string $country): void
    {
        $this->country = $country;
    }

    public function getStatus(): ?string
    {
        return $this->status;
    }

    protected function setStatus(?string $status): void
    {
        $this->status = $status;
    }

    public function getPage(): int
    {
        return $this->page;
    }

    protected function setPage(int $page): void
    {
        $this->page = $page;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    protected function setPerPage(int $perPage): void
    {
        $this->perPage = $perPage;
    }

    public function authorize(): bool
    {
        return Gate::forUser($this->user())->allows('companies.list');
    }

    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200'],
            'country' => ['nullable', Rule::in(config('companies.countries'))],
            'status' => ['nullable', Rule::in(['PENDING', 'ACTIVE', 'SUSPENDED', 'INACTIVE'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ];
    }
}
