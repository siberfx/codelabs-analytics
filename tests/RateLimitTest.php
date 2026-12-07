<?php

use Illuminate\Support\Facades\Http;
use Siberfx\CodelabStats\CodelabStatsServiceProvider;

function enableRoutes(int $rateLimit): void
{
    config([
        'codelab-stats.routes.enabled' => true,
        'codelab-stats.routes.middleware' => [],
        'codelab-stats.routes.rate_limit' => $rateLimit,
    ]);

    app()->getProvider(CodelabStatsServiceProvider::class)->boot();
    app('router')->getRoutes()->refreshNameLookups();
}

it('rate-limits the routes per minute', function () {
    enableRoutes(2);
    Http::fake([API.'/*' => mockResponse('stats-empty')]);

    $url = '/codelab-stats/stats?name=page&from=2026-09-01&to=2026-09-02';

    $this->getJson($url)->assertOk();
    $this->getJson($url)->assertOk();
    $this->getJson($url)->assertTooManyRequests();

    $this->travel(61)->seconds();

    $this->getJson($url)->assertOk();
});

it('turns the limiter off with 0', function () {
    enableRoutes(0);
    Http::fake([API.'/*' => mockResponse('stats-empty')]);

    foreach (range(1, 5) as $ignored) {
        $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-09-02')->assertOk();
    }
});

it('limits 60 requests per minute by default', function () {
    expect(config('codelab-stats.routes.rate_limit'))->toBe(60);
});
