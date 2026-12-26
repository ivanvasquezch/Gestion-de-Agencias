<?php

namespace App\Support\Common;

use RuntimeException;

class IdempotencyException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
