<?php

namespace App\Domain\Companies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SearchCompaniesResponse extends JsonResource
{
    public function toArray(Request $request): array
    {
        $page = $this->resource;

        return [
            'data' => CompanySummaryResponse::collection($page->items())->resolve($request),
            'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
        ];
    }
}
