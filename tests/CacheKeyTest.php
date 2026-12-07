<?php

use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Siberfx\CodelabStats\Facades\CodelabStats;

beforeEach(function () {
    Carbon::setTestNow('2026-09-24 12:00:00');
    Http::fake([API.'/*' => mockResponse('stats-empty')]);

    $this->keys = [];
    Event::listen(KeyWritten::class, fn (KeyWritten $event) => $this->keys[] = $event->key);
});

it('puts the prefix and website id in the cache key', function () {
    CodelabStats::stats('page', '2026-09-01', '2026-09-10');
    CodelabStats::forWebsite(14)->stats('page', '2026-09-01', '2026-09-10');

    expect($this->keys)->toHaveCount(2)
        ->and($this->keys[0])->toMatch('/^codelab-stats:13:[0-9a-f]{32}$/')
        ->and($this->keys[1])->toMatch('/^codelab-stats:14:[0-9a-f]{32}$/');
});

it('uses a custom prefix', function () {
    config(['codelab-stats.cache.prefix' => 'shop-analytics']);

    CodelabStats::stats('page', '2026-09-01', '2026-09-10');

    expect($this->keys[0])->toStartWith('shop-analytics:13:');
});

it('gives each distinct request its own key, whatever the option order', function () {
    CodelabStats::stats('page', '2026-09-01', '2026-09-10', ['sort' => 'asc', 'per_page' => 25]);
    CodelabStats::stats('page', '2026-09-01', '2026-09-10', ['per_page' => 25, 'sort' => 'asc']);
    CodelabStats::stats('page', '2026-09-01', '2026-09-10', ['per_page' => 50, 'sort' => 'asc']);

    expect($this->keys)->toHaveCount(2)->and($this->keys[0])->not->toBe($this->keys[1]);
});
