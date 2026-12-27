<?php

namespace App\Domain\Companies;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CompanyTransitionResponse extends CompanyResultResource
{
    /** @param list<string> $warnings */
    public function __construct(CompanyDetails $data, private readonly string $apiId, array $warnings = [])
    {
        parent::__construct($data, $warnings);
    }

    /** @param array{data: array<string, int|string|null>, warnings: list<string>} $snapshot */
    public static function fromSnapshot(array $snapshot, string $apiId): self
    {
        return new self(CompanyDetails::fromArray($snapshot['data']), $apiId, $snapshot['warnings']);
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->header('ETag', '"'.$this->getData()->getVersion().'"')
            ->header('X-Api-Id', $this->apiId);
    }
}
