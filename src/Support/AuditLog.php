<?php

namespace Siberfx\CodelabStats\Support;

use Psr\Log\LoggerInterface;

/**
 * Writes who read which analytics, and which calls went to CodeLabs.
 * A no-op unless `audit.enabled` is true. The API key is never logged.
 */
class AuditLog
{
    public function __construct(private readonly ?LoggerInterface $logger = null) {}

    public function enabled(): bool
    {
        return $this->logger !== null;
    }

    /** @param  array<string, mixed>  $context */
    public function apiCall(array $context): void
    {
        $this->logger?->info('CodeLabs Analytics API call', $context);
    }

    /** @param  array<string, mixed>  $context */
    public function routeRequest(array $context): void
    {
        $this->logger?->info('CodeLabs Analytics route request', $context);
    }
}
