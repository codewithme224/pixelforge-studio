<?php

namespace App\Pixelforge;

use RuntimeException;

/** An error response from Pixelforge, with its code (what to branch on) and Retry-After when it sent one. */
class PixelforgeException extends RuntimeException
{
    /** Codes where the same request may work later. Nothing was created, so retrying with the same Idempotency-Key is safe. */
    private const RETRYABLE = ['rate_limit_exceeded', 'concurrency_limit_exceeded', 'overloaded', 'server_error', 'connection_failed'];

    public function __construct(public readonly int $status, public readonly string $errorCode, string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function retryable(): bool
    {
        return in_array($this->errorCode, self::RETRYABLE, true);
    }
}
