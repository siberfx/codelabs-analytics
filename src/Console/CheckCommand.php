<?php

namespace Siberfx\CodelabStats\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Siberfx\CodelabStats\CodelabStats;
use Siberfx\CodelabStats\Support\ConfigValidator;
use Throwable;

class CheckCommand extends Command
{
    protected $signature = 'codelab-stats:check
        {--watch : Keep checking every --interval seconds}
        {--interval=60 : Seconds between checks in watch mode}
        {--times=0 : Stop after this many checks in watch mode (0 = never)}';

    protected $description = 'Check the CodeLabs Analytics config, API key, website and cache';

    private bool $healthy = true;

    public function handle(CodelabStats $client, CacheFactory $cache): int
    {
        $interval = max(1, (int) $this->option('interval'));
        $times = max(0, (int) $this->option('times'));
        $run = 0;

        do {
            $run++;
            $this->healthy = true;

            if ($this->option('watch')) {
                $this->components->info('Check #'.$run.' at '.now()->toDateTimeString());
            }

            $this->runChecks($client, $cache);

            $finished = ! $this->option('watch') || ($times > 0 && $run >= $times);

            if (! $finished) {
                Sleep::for($interval)->seconds();
            }
        } while (! $finished);

        return $this->healthy ? self::SUCCESS : self::FAILURE;
    }

    private function runChecks(CodelabStats $client, CacheFactory $cache): void
    {
        /** @var array<string, mixed> $config */
        $config = (array) $this->laravel['config']->get('codelab-stats', []);
        $validator = new ConfigValidator($config, $this->laravel->environment('production'));

        $problems = [...$validator->invalid(), ...$validator->missing()];
        $this->result('Config', $problems === [], 'valid', $problems);

        foreach ($validator->warnings() as $warning) {
            $this->components->warn($warning);
        }

        if ($validator->hasApiKey()) {
            $this->checkApi($client, $config);
        } else {
            $this->result('API key', false, '', ['Skipped: no API key configured.']);
        }

        $this->checkCache($cache, $config);
    }

    /** @param  array<string, mixed>  $config */
    private function checkApi(CodelabStats $client, array $config): void
    {
        try {
            $sites = $client->websites(['per_page' => 100])['data'] ?? [];
        } catch (RequestException $e) {
            $this->result('API key', false, '', ['CodeLabs Analytics answered '.$e->response->status().'.']);

            return;
        } catch (ConnectionException) {
            $this->result('API key', false, '', ['CodeLabs Analytics could not be reached.']);

            return;
        } catch (Throwable $e) {
            $this->result('API key', false, '', [$e->getMessage()]);

            return;
        }

        $this->result('API key', true, 'accepted, '.count($sites).' '.Str::plural('website', count($sites)));

        $websiteId = $config['website_id'] ?? null;

        if ($websiteId === null || $websiteId === '') {
            return;
        }

        $ids = array_map(fn ($site): string => is_array($site) ? (string) ($site['id'] ?? '') : '', (array) $sites);
        $visible = in_array((string) $websiteId, $ids, true);

        if ($visible) {
            $this->result('Website', true, "{$websiteId} is readable");
        } elseif (count($sites) >= 100) {
            $this->components->warn("Website {$websiteId} is not among the first 100 websites of this key; it could not be confirmed.");
        } else {
            $this->result('Website', false, '', ["Website {$websiteId} is not readable with this API key. Run codelab-stats:websites."]);
        }
    }

    /** @param  array<string, mixed>  $config */
    private function checkCache(CacheFactory $cache, array $config): void
    {
        if (! ($config['cache']['enabled'] ?? true)) {
            $this->result('Cache', true, 'disabled');

            return;
        }

        $key = ($config['cache']['prefix'] ?? 'codelab-stats').':health-check';
        $value = Str::random(16);

        try {
            $store = $cache->store($config['cache']['store'] ?? null);
            $store->put($key, $value, 10);
            $read = $store->get($key);
            $store->forget($key);
        } catch (Throwable $e) {
            $this->result('Cache', false, '', ['Cache store failed: '.$e->getMessage()]);

            return;
        }

        $this->result('Cache', $read === $value, 'read and write work', ['The cache store did not return what was written.']);
    }

    /** @param  list<string>  $problems */
    private function result(string $check, bool $ok, string $detail, array $problems = []): void
    {
        $this->components->twoColumnDetail($check, $ok ? "<fg=green;options=bold>OK</> {$detail}" : '<fg=red;options=bold>FAIL</>');

        if (! $ok) {
            $this->healthy = false;

            foreach ($problems as $problem) {
                $this->components->error($problem);
            }
        }
    }
}
