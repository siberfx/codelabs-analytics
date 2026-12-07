<?php

namespace Siberfx\CodelabStats\Support;

use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;
use Siberfx\CodelabStats\Exceptions\CircuitOpen;
use Throwable;

/**
 * Stops calling CodeLabs for a while after repeated failures.
 *
 * Failures are 5xx and 429 responses and connection errors; any other response
 * shows the API is up and resets the count. After `threshold` failures in a row
 * the circuit opens for `cooldown` seconds, during which calls throw CircuitOpen
 * without reaching CodeLabs. After the cooldown one call is let through; if it
 * fails too, the circuit opens again straight away.
 *
 * State lives in the package's cache store, so it is shared by every PHP worker.
 * If that store is down the breaker simply stays closed.
 */
class CircuitBreaker
{
    /**
     * @param  array<string, mixed>  $config  the `circuit_breaker` config section
     */
    public function __construct(
        private readonly CacheRepository $cache,
        private readonly array $config,
        private readonly string $prefix,
        private readonly ?LoggerInterface $logger = null,
    ) {}

    public function enabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? false);
    }

    /** @throws CircuitOpen */
    public function guard(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $openUntil = $this->attempt(fn () => $this->cache->get($this->key('open-until')));

        if (is_int($openUntil) && $openUntil > Carbon::now()->getTimestamp()) {
            throw CircuitOpen::until($openUntil);
        }
    }

    public function record(Response $response): void
    {
        $response->serverError() || $response->status() === 429 ? $this->failure() : $this->success();
    }

    public function failure(): void
    {
        if (! $this->enabled()) {
            return;
        }

        $threshold = max(1, (int) ($this->config['threshold'] ?? 5));
        $cooldown = max(1, (int) ($this->config['cooldown'] ?? 60));

        $this->attempt(function () use ($threshold, $cooldown): void {
            $failures = (int) $this->cache->get($this->key('failures'), 0) + 1;

            if ($failures < $threshold) {
                $this->cache->put($this->key('failures'), $failures, max(300, $cooldown * 5));

                return;
            }

            $openUntil = Carbon::now()->addSeconds($cooldown)->getTimestamp();

            $this->cache->put($this->key('open-until'), $openUntil, $cooldown);
            // One more failure after the cooldown reopens the circuit at once.
            $this->cache->put($this->key('failures'), $threshold - 1, $cooldown * 5);

            $this->logger?->warning("CodeLabs Analytics: circuit breaker opened after {$failures} failures in a row; calls are skipped for {$cooldown} seconds.", [
                'failures' => $failures,
                'open_until' => Carbon::createFromTimestamp($openUntil)->toIso8601String(),
            ]);
        });
    }

    public function success(): void
    {
        if ($this->enabled()) {
            $this->attempt(fn () => $this->cache->forget($this->key('failures')));
        }
    }

    private function key(string $name): string
    {
        return "{$this->prefix}:circuit:{$name}";
    }

    private function attempt(callable $callback): mixed
    {
        try {
            return $callback();
        } catch (Throwable) {
            return null;
        }
    }
}
