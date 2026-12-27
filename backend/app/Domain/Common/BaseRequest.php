<?php

namespace App\Domain\Common;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Routing\Redirector;

abstract class BaseRequest extends FormRequest
{
    /** @param array<string, mixed> $payload */
    public static function fromPayload(array $payload, User $actor, string $requestKey): static
    {
        return static::validatedRequest('POST', $payload, $actor, $requestKey);
    }

    /** @param array<string, mixed> $payload */
    protected static function validatedRequest(string $method, array $payload, User $actor, ?string $requestKey = null): static
    {
        $request = static::create('/', $method, $payload);
        $request->setContainer(app())->setRedirector(app(Redirector::class));
        $request->setUserResolver(static fn () => $actor);
        if ($requestKey !== null) {
            $request->headers->set('Idempotency-Key', $requestKey);
        }

        $request->validateResolved();

        return $request;
    }

    final protected function passedValidation(): void
    {
        $this->hydrate($this->validated());
    }

    /** @param array<string, mixed> $data */
    abstract protected function hydrate(array $data): void;
}
