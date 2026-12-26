<?php

namespace App\Domain\Companies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanySummaryResponse extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'code' => $this->code, 'legal_name' => $this->legal_name,
            'trade_name' => $this->trade_name, 'country' => $this->country,
            'region' => $this->region, 'email' => $this->email, 'status' => $this->status,
        ];
    }
}
