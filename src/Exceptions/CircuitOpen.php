<?php

namespace Siberfx\CodelabStats\Exceptions;

use Illuminate\Support\Carbon;
use RuntimeException;

/** Thrown instead of calling CodeLabs while the circuit breaker is open. */
class CircuitOpen extends RuntimeException
{
    public function __construct(string $message, public readonly int $retryAfter)
    {
        parent::__construct($message);
    }

    public static function until(int $timestamp): self
    {
        $seconds = max(1, $timestamp - Carbon::now()->getTimestamp());

        return new self("CodeLabs Analytics is failing; calls are paused for {$seconds} more seconds.", $seconds);
    }
}
