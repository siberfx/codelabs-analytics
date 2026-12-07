<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Siberfx\CodelabStats\CodelabStatsServiceProvider;
use Siberfx\CodelabStats\Exceptions\CircuitOpen;
use Siberfx\CodelabStats\Exceptions\InvalidConfiguration;
use Siberfx\CodelabStats\Facades\CodelabStats;

beforeEach(function () {
    Carbon::setTestNow('2026-09-24 12:00:00');
    config([
        'codelab-stats.cache.enabled' => false,
        'codelab-stats.circuit_breaker' => ['enabled' => true, 'threshold' => 3, 'cooldown' => 60],
    ]);
});

/** Call the API $times times, swallowing the errors. */
function failCalls(int $times): void
{
    foreach (range(1, $times) as $ignored) {
        try {
            CodelabStats::websites();
        } catch (RequestException|ConnectionException) {
        }
    }
}

it('opens after the threshold and stops calling CodeLabs', function () {
    Log::spy();
    Http::fake([API.'/*' => Http::response(['message' => 'Server Error'], 500)]);

    failCalls(3);

    expect(fn () => CodelabStats::websites())->toThrow(CircuitOpen::class, '60 more seconds');

    Http::assertSentCount(3);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message) => str_contains($message, 'circuit breaker opened'));
});

it('counts connection errors and 429s', function () {
    Http::fake([API.'/*' => Http::sequence()
        ->pushResponse(Http::response([], 429))
        ->pushResponse(Http::response([], 503))
        ->whenEmpty(fn () => throw new ConnectionException('timeout'))]);

    failCalls(3);

    expect(fn () => CodelabStats::websites())->toThrow(CircuitOpen::class);
});

it('does not count client errors', function () {
    Http::fake([API.'/*' => mockResponse('error-unauthenticated', 401)]);

    failCalls(5);

    Http::assertSentCount(5);
});

it('resets the count on success', function () {
    Http::fake([API.'/*' => Http::sequence()
        ->pushResponse(Http::response([], 500))
        ->pushResponse(Http::response([], 500))
        ->pushResponse(mockResponse('websites'))
        ->pushResponse(Http::response([], 500))
        ->pushResponse(Http::response([], 500))
        ->pushResponse(mockResponse('websites'))]);

    failCalls(6);

    Http::assertSentCount(6);
});

it('lets one call through after the cooldown and reopens if it fails', function () {
    Http::fake([API.'/*' => Http::response([], 500)]);

    failCalls(3);
    $this->travel(61)->seconds();
    failCalls(1);

    expect(fn () => CodelabStats::websites())->toThrow(CircuitOpen::class);
    Http::assertSentCount(4);
});

it('closes again once a call succeeds after the cooldown', function () {
    Http::fake([API.'/*' => Http::sequence()
        ->pushResponse(Http::response([], 500))
        ->pushResponse(Http::response([], 500))
        ->pushResponse(Http::response([], 500))
        ->whenEmpty(mockResponse('websites'))]);

    failCalls(3);
    $this->travel(61)->seconds();

    expect(CodelabStats::websites())->toBe(mockBody('websites'))
        ->and(CodelabStats::websites())->toBe(mockBody('websites'));
});

it('is off by default', function () {
    config(['codelab-stats.circuit_breaker.enabled' => false]);
    Http::fake([API.'/*' => Http::response([], 500)]);

    failCalls(10);

    Http::assertSentCount(10);
    expect(config('codelab-stats.circuit_breaker.enabled'))->toBeFalse();
});

it('keeps working when the cache store is down', function () {
    useBrokenCacheStore();
    Http::fake([API.'/*' => Http::response([], 500)]);

    failCalls(5);

    Http::assertSentCount(5);
});

it('answers 503 with Retry-After on the routes while open', function () {
    config(['codelab-stats.routes.enabled' => true, 'codelab-stats.routes.middleware' => []]);
    app()->getProvider(CodelabStatsServiceProvider::class)->boot();
    Http::fake([API.'/*' => Http::response([], 500)]);

    failCalls(3);

    $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-09-02')
        ->assertStatus(503)
        ->assertHeader('Retry-After', '60')
        ->assertJsonPath('message', 'CodeLabs Analytics is failing; calls are paused for 60 more seconds.');
});

it('reports an open circuit in the commands', function () {
    Http::fake([API.'/*' => Http::response([], 500)]);

    failCalls(3);

    $this->artisan('codelab-stats:websites')->expectsOutputToContain('paused')->assertFailed();
    $this->artisan('codelab-stats:stats page')->expectsOutputToContain('paused')->assertFailed();
});

it('rejects a zero threshold', function () {
    config(['codelab-stats.circuit_breaker.threshold' => 0]);

    app()->getProvider(CodelabStatsServiceProvider::class)->boot();
})->throws(InvalidConfiguration::class, 'circuit_breaker.threshold');
