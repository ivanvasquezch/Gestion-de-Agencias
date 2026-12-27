<?php

namespace App\Domain\Companies;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SearchCompaniesResponse extends JsonResource
{
    /** @var list<CompanySummaryResponse> */
    private array $data;

    private int $page;

    private int $perPage;

    private int $total;

    /** @param list<CompanySummaryResponse> $data */
    public function __construct(array $data, int $page, int $perPage, int $total)
    {
        parent::__construct($data);
        $this->setData($data);
        $this->setPage($page);
        $this->setPerPage($perPage);
        $this->setTotal($total);
    }

    /** @return list<CompanySummaryResponse> */
    public function getData(): array
    {
        return $this->data;
    }

    /** @param list<CompanySummaryResponse> $data */
    public function setData(array $data): void
    {
        $this->data = $data;
    }

    public function getPage(): int
    {
        return $this->page;
    }

    public function setPage(int $page): void
    {
        $this->page = $page;
    }

    public function getPerPage(): int
    {
        return $this->perPage;
    }

    public function setPerPage(int $perPage): void
    {
        $this->perPage = $perPage;
    }

    public function getTotal(): int
    {
        return $this->total;
    }

    public function setTotal(int $total): void
    {
        $this->total = $total;
    }

    public function toArray(Request $request): array
    {
        return [
            'data' => array_map(
                static fn (CompanySummaryResponse $item): array => $item->toArray($request),
                $this->getData(),
            ),
            'page' => $this->getPage(),
            'per_page' => $this->getPerPage(),
            'total' => $this->getTotal(),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('X-Api-Id', 'API-01.01.01-003');
    }
}
