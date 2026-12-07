<?php

namespace Siberfx\CodelabStats;

use DateTimeInterface;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Carbon;
use Psr\Log\LoggerInterface;
use Siberfx\CodelabStats\Data\DashboardSummary;
use Siberfx\CodelabStats\Data\StatsReport;
use Siberfx\CodelabStats\Data\WebsiteList;
use Siberfx\CodelabStats\Exceptions\CircuitOpen;
use Siberfx\CodelabStats\Exceptions\MissingConfiguration;
use Siberfx\CodelabStats\Support\AuditLog;
use Siberfx\CodelabStats\Support\CircuitBreaker;
use Throwable;

/**
 * Client for the CodeLabs Analytics API (https://analytics.code-labs.nl).
 *
 * Every method returns the decoded JSON body and throws a RequestException
 * when the API answers with a 4xx/5xx, so failures are never cached.
 *
 * @phpstan-consistent-constructor
 */
class CodelabStats
{
    /** Metrics fetched by summary(), with the page size requested for each. */
    public const array SUMMARY_METRICS = [
        'pageviews' => [Report::Pageview, 100],
        'visitors' => [Report::Visitor, 100],
        'countries' => [Report::Country, 5],
        'pages' => [Report::Page, 5],
        'devices' => [Report::Device, 10],
        'referrers' => [Report::Referrer, 5],
    ];

    /**
     * @param  array<string, mixed>  $config  the `codelab-stats` config array
     */
    public function __construct(
        private readonly HttpFactory $http,
        private readonly CacheRepository $cache,
        private readonly array $config,
        private readonly int|string|null $websiteId = null,
        private readonly ?LoggerInterface $logger = null,
        private readonly ?AuditLog $audit = null,
    ) {}

    /** A copy of this client that reports on another website. */
    public function forWebsite(int|string $websiteId): static
    {
        return new static($this->http, $this->cache, $this->config, $websiteId, $this->logger, $this->audit);
    }

    public function websiteId(): string
    {
        $id = $this->websiteId ?? $this->config['website_id'] ?? null;

        if ($id === null || $id === '') {
            throw MissingConfiguration::websiteId();
        }

        return (string) $id;
    }

    /**
     * The websites the API key can read. Not cached — this is a setup call.
     *
     * @param  array<string, mixed>  $params  e.g. search, sort_by, sort, per_page, page
     * @return array<string, mixed>
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    public function websites(array $params = []): array
    {
        return $this->send('websites', $params);
    }

    /**
     * One stats report for the configured website.
     *
     * @param  Report|string  $name  a Report, or its name (browser, page, operating_system, …)
     * @param  array<string, mixed>  $params  search, search_by, sort_by, sort, per_page, page
     * @return array<string, mixed>
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    public function stats(Report|string $name, DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        $name = $name instanceof Report ? $name->value : $name;
        $query = ['name' => $name, 'from' => $this->date($from), 'to' => $this->date($to)] + $params;

        return $this->remember("stats/{$this->websiteId()}", $query, $this->ttlFor($query['to']));
    }

    /**
     * One shortcut per report; each takes the same arguments as stats() after the name.
     *
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function browsers(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Browser, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function campaigns(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Campaign, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function cities(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::City, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function continents(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Continent, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function countries(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Country, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function devices(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Device, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function events(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Event, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function languages(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Language, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function operatingSystems(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::OperatingSystem, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function pages(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Page, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function pageviews(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Pageview, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function referrers(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Referrer, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function screenResolutions(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::ScreenResolution, $from, $to, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function visitors(DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): array
    {
        return $this->stats(Report::Visitor, $from, $to, $params);
    }

    /**
     * Headline numbers for a dashboard: pageview and visitor totals plus the
     * top countries, pages, devices and referrers.
     *
     * @return array{pageviews: int, visitors: int, countries: list<array<string, mixed>>, pages: list<array<string, mixed>>, devices: list<array<string, mixed>>, referrers: list<array<string, mixed>>}
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    public function summary(DateTimeInterface|string $from, DateTimeInterface|string $to): array
    {
        $queries = [];

        foreach (self::SUMMARY_METRICS as $key => [$report, $perPage]) {
            $queries[$key] = ['name' => $report->value, 'from' => $this->date($from), 'to' => $this->date($to), 'per_page' => $perPage];
        }

        // Cached metrics come from the cache; the rest are fetched in parallel.
        $bodies = $this->rememberMany("stats/{$this->websiteId()}", $queries, $this->ttlFor($this->date($to)));
        $rows = array_map($this->rows(...), $bodies);

        return [
            'pageviews' => $this->total($rows['pageviews']),
            'visitors' => $this->total($rows['visitors']),
            'countries' => $rows['countries'],
            'pages' => $rows['pages'],
            'devices' => $rows['devices'],
            'referrers' => $rows['referrers'],
        ];
    }

    /**
     * stats() as a typed StatsReport (rows as Row objects, raw body kept).
     *
     * @param  array<string, mixed>  $params
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    public function report(Report|string $name, DateTimeInterface|string $from, DateTimeInterface|string $to, array $params = []): StatsReport
    {
        return StatsReport::fromArray($this->stats($name, $from, $to, $params));
    }

    /**
     * summary() as a typed DashboardSummary.
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    public function dashboard(DateTimeInterface|string $from, DateTimeInterface|string $to): DashboardSummary
    {
        return DashboardSummary::fromArray($this->summary($from, $to));
    }

    /**
     * websites() as a typed WebsiteList.
     *
     * @param  array<string, mixed>  $params
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    public function websiteList(array $params = []): WebsiteList
    {
        return WebsiteList::fromArray($this->websites($params));
    }

    /**
     * The `data` rows of a report body.
     *
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private function rows(array $body): array
    {
        $data = $body['data'] ?? [];

        return is_array($data) ? array_values(array_filter($data, is_array(...))) : [];
    }

    /** @param  list<array<string, mixed>>  $rows */
    private function total(array $rows): int
    {
        return array_sum(array_map(fn (array $row): int => (int) ($row['count'] ?? 0), $rows));
    }

    /** A range that reaches today is still changing, so it is cached briefly. */
    private function ttlFor(string $to): int
    {
        $ttl = $this->config['cache']['ttl'] ?? [];

        return $to >= Carbon::today()->toDateString()
            ? (int) ($ttl['live'] ?? 30)
            : (int) ($ttl['historical'] ?? 300);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function remember(string $path, array $query, int $ttl): array
    {
        return $this->rememberMany($path, [$query], $ttl)[0];
    }

    /**
     * Serves what it can from the cache and fetches the rest, in parallel when
     * there is more than one. Successful bodies are cached even when another
     * request fails; the first failure is then thrown. Failures are never cached.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, array<string, mixed>>  $queries
     * @return array<TKey, array<string, mixed>>
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    private function rememberMany(string $path, array $queries, int $ttl): array
    {
        $useCache = ($this->config['cache']['enabled'] ?? true) && $ttl > 0;
        $bodies = [];

        if ($useCache) {
            foreach ($queries as $i => $query) {
                // A broken cache store must not take the stats down with it: fall back to a live fetch.
                try {
                    $cached = $this->cache->get($this->cacheKey($path, $query));
                } catch (Throwable $e) {
                    $this->cacheFailed($e);
                    $useCache = false;

                    break;
                }

                if (is_array($cached)) {
                    $bodies[$i] = $cached;
                }
            }
        }

        $missing = array_diff_key($queries, $bodies);

        if ($missing === []) {
            return $this->inOrder($queries, $bodies);
        }

        [$fetched, $error] = $this->sendMany($path, $missing);

        foreach ($fetched as $i => $body) {
            $bodies[$i] = $body;

            if ($useCache) {
                try {
                    $this->cache->put($this->cacheKey($path, $queries[$i]), $body, $ttl);
                } catch (Throwable $e) {
                    $this->cacheFailed($e);
                    $useCache = false;
                }
            }
        }

        if ($error !== null) {
            throw $error;
        }

        return $this->inOrder($queries, $bodies);
    }

    /**
     * @template TKey of array-key
     *
     * @param  array<TKey, mixed>  $queries
     * @param  array<TKey, array<string, mixed>>  $bodies
     * @return array<TKey, array<string, mixed>>
     */
    private function inOrder(array $queries, array $bodies): array
    {
        return array_replace(array_intersect_key($queries, $bodies), $bodies);
    }

    private function cacheFailed(Throwable $e): void
    {
        $this->logger?->warning('CodeLabs Analytics: the cache store failed, fetching live instead.', [
            'exception' => $e->getMessage(),
        ]);
    }

    /**
     * `{prefix}:{websiteId}:{hash}` — the website ID is spelled out so one site's
     * entries can be told apart in the store; the hash covers the base URL, path
     * and the sorted query, so every distinct request gets its own entry.
     *
     * @param  array<string, mixed>  $query
     */
    private function cacheKey(string $path, array $query): string
    {
        ksort($query);

        $prefix = $this->config['cache']['prefix'] ?? 'codelab-stats';

        return $prefix.':'.$this->websiteId().':'.md5($this->baseUrl().'|'.$path.'|'.http_build_query($query));
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws RequestException
     * @throws ConnectionException
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    private function send(string $path, array $query): array
    {
        $breaker = $this->circuitBreaker();
        $breaker->guard();

        $request = $this->configure($this->http->acceptJson());
        $started = hrtime(true);

        try {
            $result = $request->get($path, $query);
        } catch (ConnectionException $e) {
            $result = $e;
        }

        return $this->handle($result, $path, $query, $started, $breaker);
    }

    /**
     * Sends several requests to one endpoint concurrently (Http::pool).
     * A batch counts as one success or one failure for the circuit breaker.
     *
     * @template TKey of array-key
     *
     * @param  array<TKey, array<string, mixed>>  $queries
     * @return array{0: array<TKey, array<string, mixed>>, 1: RequestException|ConnectionException|null}
     *
     * @throws MissingConfiguration
     * @throws CircuitOpen
     */
    private function sendMany(string $path, array $queries): array
    {
        if (count($queries) === 1) {
            $i = array_key_first($queries);

            try {
                return [[$i => $this->send($path, $queries[$i])], null];
            } catch (RequestException|ConnectionException $e) {
                return [[], $e];
            }
        }

        $breaker = $this->circuitBreaker();
        $breaker->guard();

        $this->apiKey(); // fail on a missing key before any request is built
        $started = hrtime(true);

        try {
            $results = $this->http->pool(function (Pool $pool) use ($path, $queries): void {
                foreach ($queries as $i => $query) {
                    $this->configure($pool->as((string) $i))->get($path, $query);
                }
            });
        } catch (ConnectionException $e) {
            $results = array_fill_keys(array_map(strval(...), array_keys($queries)), $e);
        }

        $bodies = [];
        $error = null;
        $failed = false;

        foreach ($queries as $i => $query) {
            $result = $results[(string) $i] ?? new ConnectionException('CodeLabs Analytics sent no response.');
            $failed = $failed || $this->countsAsFailure($result);

            try {
                $bodies[$i] = $this->handle($result, $path, $query, $started);
            } catch (RequestException|ConnectionException $e) {
                $error ??= $e;
            }
        }

        $failed ? $breaker->failure() : $breaker->success();

        return [$bodies, $error];
    }

    private function configure(PendingRequest $request): PendingRequest
    {
        return $request
            ->baseUrl($this->baseUrl())
            ->withToken($this->apiKey())
            ->acceptJson()
            ->timeout((int) ($this->config['timeout'] ?? 10));
    }

    private function countsAsFailure(mixed $result): bool
    {
        return $result instanceof ConnectionException
            || ($result instanceof Response && ($result->serverError() || $result->status() === 429));
    }

    /**
     * Records the outcome (circuit breaker, audit log) and returns the body,
     * or throws for a failed response or a connection error.
     *
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     *
     * @throws RequestException
     * @throws ConnectionException
     */
    private function handle(mixed $result, string $path, array $query, int|float $started, ?CircuitBreaker $breaker = null): array
    {
        if ($result instanceof Throwable) {
            if ($result instanceof ConnectionException) {
                $breaker?->failure();
                $this->audit($path, $query, 'connection_error', $started);
            }

            throw $result;
        }

        if (! $result instanceof Response) {
            throw new ConnectionException('CodeLabs Analytics sent no response.');
        }

        $breaker?->record($result);
        $this->audit($path, $query, $result->status(), $started);

        $body = $result->throw()->json();

        return is_array($body) ? $body : [];
    }

    /** @param  array<string, mixed>  $query */
    private function audit(string $path, array $query, int|string $status, int|float $started): void
    {
        if (! $this->audit?->enabled()) {
            return;
        }

        $this->audit->apiCall([
            'endpoint' => $path,
            'website_id' => str_starts_with($path, 'stats/') ? $this->websiteId() : null,
            'report' => $query['name'] ?? null,
            'from' => $query['from'] ?? null,
            'to' => $query['to'] ?? null,
            'options' => array_diff_key($query, array_flip(['name', 'from', 'to'])),
            'status' => $status,
            'duration_ms' => (int) round((hrtime(true) - $started) / 1e6),
        ]);
    }

    private function circuitBreaker(): CircuitBreaker
    {
        return new CircuitBreaker(
            $this->cache,
            (array) ($this->config['circuit_breaker'] ?? []),
            (string) ($this->config['cache']['prefix'] ?? 'codelab-stats'),
            $this->logger,
        );
    }

    /**
     * The API key: read from `key_file` when that is set (so only the path is
     * ever cached by `config:cache`), otherwise taken from `key`.
     *
     * @throws MissingConfiguration
     */
    private function apiKey(): string
    {
        $file = $this->config['key_file'] ?? null;

        if (is_string($file) && $file !== '') {
            $key = is_file($file) && is_readable($file) ? trim((string) file_get_contents($file)) : '';

            if ($key === '') {
                throw MissingConfiguration::keyFile($file);
            }

            return $key;
        }

        $key = $this->config['key'] ?? null;

        if (! is_string($key) || $key === '') {
            throw MissingConfiguration::key();
        }

        return $key;
    }

    private function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? 'https://analytics.code-labs.nl/api/v1'), '/');
    }

    private function date(DateTimeInterface|string $date): string
    {
        return $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;
    }
}
