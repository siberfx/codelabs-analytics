<?php

use Siberfx\CodelabStats\CodelabStatsServiceProvider;
use Siberfx\CodelabStats\Exceptions\InvalidConfiguration;
use Siberfx\CodelabStats\Support\ConfigValidator;

function bootProvider(): void
{
    app()->getProvider(CodelabStatsServiceProvider::class)->boot();
}

it('boots with the default config', function () {
    bootProvider();

    expect((new ConfigValidator(config('codelab-stats')))->invalid())->toBe([]);
});

it('refuses to boot with a bad value', function (string $key, mixed $value, string $message) {
    config(["codelab-stats.{$key}" => $value]);

    expect(fn () => bootProvider())->toThrow(InvalidConfiguration::class, $message);
})->with([
    'relative base url' => ['base_url', 'analytics.code-labs.nl/api/v1', 'base_url must be an http(s) URL'],
    'ftp base url' => ['base_url', 'ftp://analytics.code-labs.nl', 'base_url must be an http(s) URL'],
    'zero timeout' => ['timeout', 0, 'timeout must be a whole number'],
    'negative live ttl' => ['cache.ttl.live', -1, 'cache.ttl.live'],
    'text historical ttl' => ['cache.ttl.historical', 'long', 'cache.ttl.historical'],
    'negative rate limit' => ['routes.rate_limit', -5, 'routes.rate_limit'],
]);

it('lists every problem at once', function () {
    config(['codelab-stats.base_url' => 'nope', 'codelab-stats.timeout' => 0]);

    expect(fn () => bootProvider())->toThrow(
        InvalidConfiguration::class,
        "CodeLabs Analytics is misconfigured:\n- base_url must be an http(s) URL, got 'nope'. Check CODELAB_STATS_BASE_URL.\n- timeout",
    );
});

it('still boots without a key or website id', function () {
    config(['codelab-stats.key' => null, 'codelab-stats.website_id' => null]);

    bootProvider();

    expect((new ConfigValidator(config('codelab-stats')))->missing())->toHaveCount(2);
});

it('accepts a key file instead of a key', function () {
    config(['codelab-stats.key' => null, 'codelab-stats.key_file' => '/run/secrets/key']);

    expect((new ConfigValidator(config('codelab-stats')))->missing())->toBe([]);
});

it('warns about an inline key in production only', function () {
    expect((new ConfigValidator(config('codelab-stats'), production: true))->warnings())
        ->toHaveCount(1)
        ->{0}->toContain('CODELAB_STATS_KEY_FILE')
        ->and((new ConfigValidator(config('codelab-stats'), production: false))->warnings())->toBe([]);
});

it('warns when both a key and a key file are set', function () {
    config(['codelab-stats.key_file' => '/run/secrets/key']);

    expect((new ConfigValidator(config('codelab-stats')))->warnings())
        ->{0}->toContain('the key file wins');
});

it('warns about a plain http base url', function () {
    config(['codelab-stats.base_url' => 'http://analytics.internal/api/v1']);

    expect((new ConfigValidator(config('codelab-stats')))->warnings())
        ->{0}->toContain('https');
});
