<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Siberfx\CodelabStats\Exceptions\MissingConfiguration;
use Siberfx\CodelabStats\Facades\CodelabStats;

beforeEach(function () {
    $this->keyFile = tempnam(sys_get_temp_dir(), 'codelab-key');
});

afterEach(function () {
    @unlink($this->keyFile);
});

it('reads the API key from a file', function () {
    file_put_contents($this->keyFile, "file-key\n");
    config(['codelab-stats.key' => null, 'codelab-stats.key_file' => $this->keyFile]);
    Http::fake([API.'/websites*' => mockResponse('websites')]);

    CodelabStats::websites();

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer file-key'));
});

it('prefers the key file over an inline key', function () {
    file_put_contents($this->keyFile, 'file-key');
    config(['codelab-stats.key_file' => $this->keyFile]);
    Http::fake([API.'/websites*' => mockResponse('websites')]);

    CodelabStats::websites();

    Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer file-key'));
});

it('fails clearly when the key file is missing', function () {
    config(['codelab-stats.key_file' => '/no/such/codelab-key']);
    Http::fake();

    CodelabStats::websites();
})->throws(MissingConfiguration::class, '/no/such/codelab-key');

it('fails clearly when the key file is empty', function () {
    file_put_contents($this->keyFile, "  \n");
    config(['codelab-stats.key_file' => $this->keyFile]);
    Http::fake();

    CodelabStats::websites();
})->throws(MissingConfiguration::class, 'CODELAB_STATS_KEY_FILE');
