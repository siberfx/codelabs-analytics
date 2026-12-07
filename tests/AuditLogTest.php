<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Siberfx\CodelabStats\CodelabStatsServiceProvider;
use Siberfx\CodelabStats\Facades\CodelabStats;

beforeEach(function () {
    Carbon::setTestNow('2026-09-24 12:00:00');
    config(['codelab-stats.audit.enabled' => true]);

    $this->entries = [];
    Log::listen(fn ($event) => $this->entries[] = ['message' => $event->message, 'context' => $event->context]);
});

it('logs each API call without the key', function () {
    Http::fake([API.'/*' => mockResponse('stats-country')]);

    CodelabStats::stats('country', '2026-09-01', '2026-09-10', ['per_page' => 25]);

    expect($this->entries)->toHaveCount(1)
        ->and($this->entries[0]['message'])->toBe('CodeLabs Analytics API call')
        ->and($this->entries[0]['context'])->toMatchArray([
            'endpoint' => 'stats/13',
            'website_id' => '13',
            'report' => 'country',
            'from' => '2026-09-01',
            'to' => '2026-09-10',
            'options' => ['per_page' => 25],
            'status' => 200,
        ])
        ->and($this->entries[0]['context']['duration_ms'])->toBeInt()
        ->and(json_encode($this->entries))->not->toContain('test-key');
});

it('logs failed and unreachable calls', function () {
    Http::fake([API.'/*' => Http::sequence()
        ->pushResponse(mockResponse('error-unauthenticated', 401))
        ->whenEmpty(fn () => throw new ConnectionException('timeout'))]);

    rescue(fn () => CodelabStats::websites(), report: false);
    rescue(fn () => CodelabStats::websites(), report: false);

    expect(array_column(array_column($this->entries, 'context'), 'status'))->toBe([401, 'connection_error']);
});

it('does not log cache hits', function () {
    Http::fake([API.'/*' => mockResponse('stats-empty')]);

    CodelabStats::stats('page', '2026-09-01', '2026-09-10');
    CodelabStats::stats('page', '2026-09-01', '2026-09-10');

    expect($this->entries)->toHaveCount(1);
});

it('logs nothing when disabled', function () {
    config(['codelab-stats.audit.enabled' => false]);
    Http::fake([API.'/*' => mockResponse('stats-empty')]);

    CodelabStats::stats('page', '2026-09-01', '2026-09-10');

    expect($this->entries)->toBe([]);
});

it('writes to the configured channel', function () {
    config([
        'logging.channels.analytics-audit' => ['driver' => 'single', 'path' => storage_path('logs/audit-test.log')],
        'codelab-stats.audit.channel' => 'analytics-audit',
    ]);
    Http::fake([API.'/*' => mockResponse('stats-empty')]);
    @unlink(storage_path('logs/audit-test.log'));

    CodelabStats::stats('page', '2026-09-01', '2026-09-10');

    expect(file_get_contents(storage_path('logs/audit-test.log')))->toContain('CodeLabs Analytics API call');
    unlink(storage_path('logs/audit-test.log'));
});

it('logs route requests with the user and IP', function () {
    config(['codelab-stats.routes.enabled' => true, 'codelab-stats.routes.middleware' => []]);
    app()->getProvider(CodelabStatsServiceProvider::class)->boot();
    app('router')->getRoutes()->refreshNameLookups();
    Http::fake([API.'/*' => mockResponse('stats-empty')]);

    $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-09-02&per_page=25')->assertOk();

    $route = collect($this->entries)->firstWhere('message', 'CodeLabs Analytics route request');

    expect($route['context'])->toMatchArray([
        'route' => 'codelab-stats.stats',
        'user_id' => null,
        'ip' => '127.0.0.1',
        'query' => ['name' => 'page', 'from' => '2026-09-01', 'to' => '2026-09-02', 'per_page' => '25'],
        'status' => 200,
    ]);
});
