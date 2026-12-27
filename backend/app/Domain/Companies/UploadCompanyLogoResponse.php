<?php

namespace App\Domain\Companies;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class UploadCompanyLogoResponse extends JsonResource
{
    public static $wrap = null;

    private string $companyId;

    private string $logoId;

    private int $version;

    /** @param array{company_id: string, logo_id: string, version: int} $result */
    public function __construct(array $result)
    {
        parent::__construct($result);
        $this->setCompanyId($result['company_id']);
        $this->setLogoId($result['logo_id']);
        $this->setVersion($result['version']);
    }

    public function getCompanyId(): string
    {
        return $this->companyId;
    }

    public function setCompanyId(string $companyId): void
    {
        $this->companyId = $companyId;
    }

    public function getLogoId(): string
    {
        return $this->logoId;
    }

    public function setLogoId(string $logoId): void
    {
        $this->logoId = $logoId;
    }

    public function getVersion(): int
    {
        return $this->version;
    }

    public function setVersion(int $version): void
    {
        $this->version = $version;
    }

    public function toArray(Request $request): array
    {
        return $this->snapshot();
    }

    public function snapshot(): array
    {
        return [
            'company_id' => $this->getCompanyId(),
            'logo_id' => $this->getLogoId(),
            'version' => $this->getVersion(),
        ];
    }

    public function withResponse(Request $request, JsonResponse $response): void
    {
        $response->setStatusCode(201)
            ->header('ETag', '"'.$this->getVersion().'"')
            ->header('X-Api-Id', 'API-01.01.01-011');
    }
}
