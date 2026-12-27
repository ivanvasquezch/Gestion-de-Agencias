<?php

namespace App\Domain\Companies;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CompanySummaryResponse extends JsonResource
{
    private string $id;

    private string $code;

    private string $legalName;

    private ?string $tradeName;

    private string $country;

    private ?string $region;

    private string $email;

    private string $status;

    public function __construct(
        string $id,
        string $code,
        string $legalName,
        ?string $tradeName,
        string $country,
        ?string $region,
        string $email,
        string $status,
    ) {
        parent::__construct(null);
        $this->setId($id);
        $this->setCode($code);
        $this->setLegalName($legalName);
        $this->setTradeName($tradeName);
        $this->setCountry($country);
        $this->setRegion($region);
        $this->setEmail($email);
        $this->setStatus($status);
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function setId(string $id): void
    {
        $this->id = $id;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): void
    {
        $this->code = $code;
    }

    public function getLegalName(): string
    {
        return $this->legalName;
    }

    public function setLegalName(string $legalName): void
    {
        $this->legalName = $legalName;
    }

    public function getTradeName(): ?string
    {
        return $this->tradeName;
    }

    public function setTradeName(?string $tradeName): void
    {
        $this->tradeName = $tradeName;
    }

    public function getCountry(): string
    {
        return $this->country;
    }

    public function setCountry(string $country): void
    {
        $this->country = $country;
    }

    public function getRegion(): ?string
    {
        return $this->region;
    }

    public function setRegion(?string $region): void
    {
        $this->region = $region;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): void
    {
        $this->email = $email;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function setStatus(string $status): void
    {
        $this->status = $status;
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->getId(),
            'code' => $this->getCode(),
            'legal_name' => $this->getLegalName(),
            'trade_name' => $this->getTradeName(),
            'country' => $this->getCountry(),
            'region' => $this->getRegion(),
            'email' => $this->getEmail(),
            'status' => $this->getStatus(),
        ];
    }
}
