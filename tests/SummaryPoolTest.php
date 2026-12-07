<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Siberfx\CodelabStats\Exceptions\CircuitOpen;
use Siberfx\CodelabStats\Facades\CodelabStats;

beforeEach(fn () => Carbon::setTestNow('2026-09-24 12:00:00'));

function fakeSummaryApi(array $failing = [], int $status = 500): void
{
    Http::fake(function (Request $request) use ($failing, $status) {
        if (in_array($request['name'], $failing, true)) {
            return Http::response(['message' => 'Server Error'], $status);
        }

        return mockResponse(in_array($request['name'], ['pageview', 'visitor', 'country'], true) ? 'stats-'.$request['name'] : 'stats-empty');
    });
}

it('fetches all six metrics on a cold cache', function () {
    fakeSummaryApi();

    $summary = CodelabStats::summary('2026-09-01', '2026-09-02');

    expect($summary['pageviews'])->toBe(15)->and($summary['visitors'])->toBe(3);
    Http::assertSentCount(6);
    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer test-key'));
});

it('sends nothing on a warm cache', function () {
    fakeSummaryApi();

    $first = CodelabStats::summary('2026-09-01', '2026-09-02');
    $second = CodelabStats::summary('2026-09-01', '2026-09-02');

    expect($second)->toBe($first);
    Http::assertSentCount(6);
});

it('shares the cache with stats()', function () {
    fakeSummaryApi();

    CodelabStats::stats('country', '2026-09-01', '2026-09-02', ['per_page' => 5]);
    CodelabStats::stats('page', '2026-09-01', '2026-09-02', ['per_page' => 5]);
    CodelabStats::summary('2026-09-01', '2026-09-02');

    Http::assertSentCount(6); // 2 + the 4 metrics that were not cached yet
});

it('keeps the metric order whatever is cached', function () {
    fakeSummaryApi();

    CodelabStats::stats('referrer', '2026-09-01', '2026-09-02', ['per_page' => 5]);

    expect(array_keys(CodelabStats::summary('2026-09-01', '2026-09-02')))
        ->toBe(['pageviews', 'visitors', 'countries', 'pages', 'devices', 'referrers']);
});

it('throws the failure but caches the metrics that worked', function () {
    $deviceFails = true;
    Http::fake(function (Request $request) use (&$deviceFails) {
        return $request['name'] === 'device' && $deviceFails
            ? Http::response(['message' => 'Server Error'], 500)
            : mockResponse('stats-empty');
    });

    expect(fn () => CodelabStats::summary('2026-09-01', '2026-09-02'))->toThrow(RequestException::class);

    $deviceFails = false;
    CodelabStats::summary('2026-09-01', '2026-09-02');

    Http::assertSentCount(7); // 6, then only device again
    expect(Http::recorded(fn (Request $request) => $request['name'] === 'device'))->toHaveCount(2);
});

it('throws a connection error from the pool', function () {
    Http::fake(fn () => throw new ConnectionException('timeout'));

    CodelabStats::summary('2026-09-01', '2026-09-02');
})->throws(ConnectionException::class);

it('counts a failed batch once for the circuit breaker', function () {
    config(['codelab-stats.cache.enabled' => false, 'codelab-stats.circuit_breaker' => ['enabled' => true, 'threshold' => 2, 'cooldown' => 60]]);
    fakeSummaryApi(failing: ['pageview', 'visitor', 'country', 'page', 'device', 'referrer']);

    rescue(fn () => CodelabStats::summary('2026-09-01', '2026-09-02'), report: false);
    rescue(fn () => CodelabStats::summary('2026-09-01', '2026-09-02'), report: false);

    Http::assertSentCount(12);
    expect(fn () => CodelabStats::summary('2026-09-01', '2026-09-02'))
        ->toThrow(CircuitOpen::class);
});

it('logs each pooled call in the audit log', function () {
    config(['codelab-stats.audit.enabled' => true]);
    $calls = [];
    Log::listen(function ($event) use (&$calls) {
        $calls[] = $event->context['report'] ?? null;
    });
    fakeSummaryApi();

    CodelabStats::summary('2026-09-01', '2026-09-02');

    expect($calls)->toBe(['pageview', 'visitor', 'country', 'page', 'device', 'referrer']);
});
