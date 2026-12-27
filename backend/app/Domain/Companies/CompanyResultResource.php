<?php

namespace App\Domain\Companies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

abstract class CompanyResultResource extends JsonResource
{
    private CompanyDetails $data;

    /** @var list<string> */
    private array $warnings;

    /** @param list<string> $warnings */
    protected function __construct(CompanyDetails $data, array $warnings)
    {
        parent::__construct($data);
        $this->setData($data);
        $this->setWarnings($warnings);
    }

    public function getData(): CompanyDetails
    {
        return $this->data;
    }

    public function setData(CompanyDetails $data): void
    {
        $this->data = $data;
    }

    /** @return list<string> */
    public function getWarnings(): array
    {
        return $this->warnings;
    }

    /** @param list<string> $warnings */
    public function setWarnings(array $warnings): void
    {
        $this->warnings = $warnings;
    }

    public function toArray(Request $request): array
    {
        return $this->snapshot();
    }

    public function snapshot(): array
    {
        return [
            'data' => $this->getData()->toArray(),
            'warnings' => $this->getWarnings(),
        ];
    }
}
