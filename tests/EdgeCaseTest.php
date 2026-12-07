<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Siberfx\CodelabStats\CodelabStatsServiceProvider;
use Siberfx\CodelabStats\Facades\CodelabStats;

beforeEach(fn () => Carbon::setTestNow('2026-09-24 12:00:00'));

describe('client', function () {
    it('fetches live when the cache store is down', function () {
        useBrokenCacheStore();
        Log::spy();
        Http::fake([API.'/*' => mockResponse('stats-country')]);

        expect(CodelabStats::stats('country', '2026-09-01', '2026-09-10'))->toBe(mockBody('stats-country'))
            ->and(CodelabStats::stats('country', '2026-09-01', '2026-09-10'))->toBe(mockBody('stats-country'));

        Http::assertSentCount(2);
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'cache store failed'));
    });

    it('returns zeros and empty lists for a summary without data', function () {
        Http::fake([API.'/*' => mockResponse('stats-empty')]);

        expect(CodelabStats::summary('2026-09-01', '2026-09-02'))->toBe([
            'pageviews' => 0,
            'visitors' => 0,
            'countries' => [],
            'pages' => [],
            'devices' => [],
            'referrers' => [],
        ]);
    });

    it('treats a body without data as empty', function () {
        Http::fake([API.'/*' => Http::response(['meta' => []])]);

        expect(CodelabStats::summary('2026-09-01', '2026-09-02')['pageviews'])->toBe(0);
    });

    it('accepts a website id given as a string', function () {
        Http::fake([API.'/*' => mockResponse('stats-empty')]);

        $client = CodelabStats::forWebsite('14');

        expect($client->websiteId())->toBe('14');
        $client->stats('page', '2026-09-01', '2026-09-10');

        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), API.'/stats/14?'));
    });

    it('throws a connection exception on a timeout', function () {
        Http::fake([API.'/*' => fn () => throw new ConnectionException('cURL error 28: timed out')]);

        CodelabStats::stats('page', '2026-09-01', '2026-09-10');
    })->throws(ConnectionException::class);
});

describe('routes', function () {
    beforeEach(function () {
        config(['codelab-stats.routes.enabled' => true, 'codelab-stats.routes.middleware' => []]);
        app()->getProvider(CodelabStatsServiceProvider::class)->boot();
        app('router')->getRoutes()->refreshNameLookups();
    });

    it('answers 502 when the summary times out', function () {
        Http::fake([API.'/*' => fn () => throw new ConnectionException('cURL error 28: timed out')]);

        $this->getJson('/codelab-stats/summary?from=2026-09-01&to=2026-09-02')
            ->assertStatus(502)
            ->assertJsonPath('message', 'CodeLabs Analytics could not be reached.');
    });

    it('answers 502 when CodeLabs has a server error', function (int $status) {
        Http::fake([API.'/*' => Http::response(['message' => 'Server Error'], $status)]);

        $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-09-02')
            ->assertStatus(502)
            ->assertJsonPath('message', "CodeLabs Analytics answered with status {$status}.")
            ->assertJsonPath('upstream_status', $status);
    })->with([500, 502, 503]);

    it('still serves the routes when the cache store is down', function () {
        useBrokenCacheStore();
        Http::fake([API.'/*' => mockResponse('stats-empty')]);

        $this->getJson('/codelab-stats/stats?name=page&from=2026-09-01&to=2026-09-02')->assertOk();
    });
});
