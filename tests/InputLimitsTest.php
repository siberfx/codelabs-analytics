<?php

use Illuminate\Support\Facades\Http;
use Siberfx\CodelabStats\CodelabStatsServiceProvider;
use Siberfx\CodelabStats\Exceptions\InvalidConfiguration;

beforeEach(function () {
    config(['codelab-stats.routes.enabled' => true, 'codelab-stats.routes.middleware' => []]);
    app()->getProvider(CodelabStatsServiceProvider::class)->boot();
    Http::fake([API.'/*' => mockResponse('stats-empty')]);
});

it('accepts page 1000 and rejects page 1001', function () {
    $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-09-02&page=1000')->assertOk();

    $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-09-02&page=1001')
        ->assertUnprocessable()
        ->assertJsonValidationErrors('page');
});

it('caps the range at 731 days by default', function (string $route) {
    $this->getJson("/codelab-stats/{$route}from=2024-01-01&to=2026-01-01")->assertOk(); // 731 days

    $this->getJson("/codelab-stats/{$route}from=2024-01-01&to=2026-01-02")
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to' => 'at most 731 days']);
})->with(['summary?', 'stats?name=page&']);

it('uses a custom range cap', function () {
    config(['codelab-stats.routes.max_range_days' => 31]);

    $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-10-02')->assertOk();
    $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-10-03')->assertUnprocessable();
});

it('turns the range cap off with 0', function () {
    config(['codelab-stats.routes.max_range_days' => 0]);

    $this->getJson('/codelab-stats/stats?name=page&from=2016-01-01&to=2026-01-01')->assertOk();
});

it('rejects a negative range cap', function () {
    config(['codelab-stats.routes.max_range_days' => -1]);

    app()->getProvider(CodelabStatsServiceProvider::class)->boot();
})->throws(InvalidConfiguration::class, 'routes.max_range_days');
