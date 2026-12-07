<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

it('passes when everything works', function () {
    Http::fake([API.'/websites*' => mockResponse('websites')]);

    $this->artisan('codelab-stats:check')
        ->expectsOutputToContain('accepted, 2 websites')
        ->expectsOutputToContain('13 is readable')
        ->expectsOutputToContain('read and write work')
        ->doesntExpectOutputToContain('FAIL')
        ->assertSuccessful();
});

it('fails on a rejected key', function () {
    Http::fake([API.'/websites*' => mockResponse('error-unauthenticated', 401)]);

    $this->artisan('codelab-stats:check')
        ->expectsOutputToContain('answered 401')
        ->assertFailed();
});

it('fails when CodeLabs cannot be reached', function () {
    Http::fake([API.'/*' => fn () => throw new ConnectionException('timeout')]);

    $this->artisan('codelab-stats:check')
        ->expectsOutputToContain('could not be reached')
        ->assertFailed();
});

it('fails without an API key and does not call CodeLabs', function () {
    config(['codelab-stats.key' => null]);
    Http::fake();

    $this->artisan('codelab-stats:check')
        ->expectsOutputToContain('CODELAB_STATS_KEY')
        ->assertFailed();

    Http::assertNothingSent();
});

it('fails when the key cannot read the website', function () {
    config(['codelab-stats.website_id' => 99]);
    Http::fake([API.'/websites*' => mockResponse('websites')]);

    $this->artisan('codelab-stats:check')
        ->expectsOutputToContain('Website 99 is not readable')
        ->assertFailed();
});

it('fails when the cache store is broken', function () {
    Http::fake([API.'/websites*' => mockResponse('websites')]);
    useBrokenCacheStore();

    $this->artisan('codelab-stats:check')
        ->expectsOutputToContain('Redis is down')
        ->assertFailed();
});

it('shows config warnings', function () {
    $keyFile = tempnam(sys_get_temp_dir(), 'codelab-key');
    file_put_contents($keyFile, 'file-key');
    config(['codelab-stats.key_file' => $keyFile]);
    Http::fake([API.'/websites*' => mockResponse('websites')]);

    $this->artisan('codelab-stats:check')
        ->expectsOutputToContain('the key file wins')
        ->assertSuccessful();

    unlink($keyFile);
});

it('keeps checking in watch mode', function () {
    Sleep::fake();
    Http::fake([API.'/websites*' => mockResponse('websites')]);

    $this->artisan('codelab-stats:check --watch --interval=30 --times=3')
        ->expectsOutputToContain('Check #3')
        ->assertSuccessful();

    Http::assertSentCount(3);
    Sleep::assertSleptTimes(2);
    Sleep::assertSequence([Sleep::for(30)->seconds(), Sleep::for(30)->seconds()]);
});
