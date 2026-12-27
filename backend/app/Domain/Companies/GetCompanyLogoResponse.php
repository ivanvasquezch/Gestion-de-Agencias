<?php

namespace App\Domain\Companies;

use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Response;

final class GetCompanyLogoResponse implements Responsable
{
    private string $bytes;

    private string $mime;

    /** @param array{bytes: string, mime: string} $image */
    public function __construct(array $image)
    {
        $this->setBytes($image['bytes']);
        $this->setMime($image['mime']);
    }

    public function getBytes(): string
    {
        return $this->bytes;
    }

    public function setBytes(string $bytes): void
    {
        $this->bytes = $bytes;
    }

    public function getMime(): string
    {
        return $this->mime;
    }

    public function setMime(string $mime): void
    {
        $this->mime = $mime;
    }

    public function toResponse($request): Response
    {
        return response($this->getBytes(), 200, [
            'Content-Type' => $this->getMime(),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Api-Id' => 'API-01.01.01-012',
        ]);
    }
}
