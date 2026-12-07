# CodeLabs Analytics for Laravel

[![Tests](https://github.com/siberfx/codelabs-analytics/actions/workflows/tests.yml/badge.svg)](https://github.com/siberfx/codelabs-analytics/actions/workflows/tests.yml)
[![Static analysis](https://github.com/siberfx/codelabs-analytics/actions/workflows/static-analysis.yml/badge.svg)](https://github.com/siberfx/codelabs-analytics/actions/workflows/static-analysis.yml)
[![Latest Version on Packagist](https://img.shields.io/packagist/v/siberfx/codelab-stats.svg)](https://packagist.org/packages/siberfx/codelab-stats)
[![License](https://img.shields.io/packagist/l/siberfx/codelab-stats.svg)](LICENSE)

A small Laravel client for [CodeLabs Analytics](https://analytics.code-labs.nl). It reads your site's
statistics with caching, builds a one-call dashboard summary, and can optionally expose read-only
JSON routes for a front-end dashboard.

- Pageviews, visitors, countries, pages, devices, referrers and every other report the API offers
- Smart caching: ranges that end today refresh every 30 seconds; past ranges are cached for 5 minutes
- Failed requests throw and are never cached
- `php artisan codelab-stats:websites` to find your website ID, `php artisan codelab-stats:stats` to check any report
- `php artisan codelab-stats:check` to verify config, API key, website and cache
- Laravel 12 and 13, PHP 8.5+

## Installation

```bash
composer require siberfx/codelab-stats
```

Add your credentials to `.env`:

```dotenv
CODELAB_STATS_KEY=your-api-key
CODELAB_STATS_WEBSITE_ID=13
```

Don't know your website ID? List the sites your key can read:

```bash
php artisan codelab-stats:websites
```

```
+----+----------------+-----------------------------+
| ID | Domain         | Created                     |
+----+----------------+-----------------------------+
| 13 | example.com    | 2026-09-24T18:38:27.000000Z |
+----+----------------+-----------------------------+
```

### Keeping the key out of the config cache

`php artisan config:cache` writes every config value, including `CODELAB_STATS_KEY`, in plain text
to `bootstrap/cache/config.php`. Anyone who can read that file can read your key. On shared or
untrusted filesystems, put the key in a file of its own instead (a Docker or Kubernetes secret
works well) and point the package at it:

```dotenv
CODELAB_STATS_KEY_FILE=/run/secrets/codelab-stats-key
```

The file is read on each API call and trimmed, so only its path is cached. When `key_file` is set it
wins over `key`; if the file is missing, unreadable or empty, the client throws
`MissingConfiguration` naming the path.

To change the defaults, publish the config file:

```bash
php artisan vendor:publish --tag=codelab-stats-config
```

## Usage

### Dashboard summary

```php
use Siberfx\CodelabStats\Facades\CodelabStats;

$summary = CodelabStats::summary('2026-09-01', now());

// [
//     'pageviews' => 1520,
//     'visitors'  => 610,
//     'countries' => [['value' => 'NL', 'count' => 320], ...], // top 5
//     'pages'     => [...],                                    // top 5
//     'devices'   => [...],                                    // top 10
//     'referrers' => [...],                                    // top 5
// ]
```

Dates can be `Y-m-d` strings or any `DateTimeInterface` (Carbon included).

`pageviews` and `visitors` are the sums of the daily rows; `summary()` fetches up to 100 of them,
so keep summary ranges to 100 days or less.

The summary needs six reports. Those already in the cache (including ones fetched earlier with
`stats()`) come from the cache; the rest are fetched **in parallel** with `Http::pool()`, so a cold
summary takes about as long as the slowest single report rather than all six in a row. Reports that
succeed are cached even if another one fails; the first failure is then thrown.

### A single report

```php
$pages = CodelabStats::stats('page', '2026-09-01', '2026-09-30', [
    'per_page' => 20,
    'sort_by'  => 'count',
    'sort'     => 'desc',
]);

$pages['data']; // [['value' => '/pricing', 'count' => 84], ...]
```

The response body is returned as-is. The name can be a string or a `Report` case, and every report
has a shortcut that takes the same arguments:

| `Report` case      | Name                | Shortcut              |
| ------------------ | ------------------- | --------------------- |
| `Browser`          | `browser`           | `browsers()`          |
| `Campaign`         | `campaign`          | `campaigns()`         |
| `City`             | `city`              | `cities()`            |
| `Continent`        | `continent`         | `continents()`        |
| `Country`          | `country`           | `countries()`         |
| `Device`           | `device`            | `devices()`           |
| `Event`            | `event`             | `events()`            |
| `Language`         | `language`          | `languages()`         |
| `OperatingSystem`  | `operating_system`  | `operatingSystems()`  |
| `Page`             | `page`              | `pages()`             |
| `Pageview`         | `pageview`          | `pageviews()`         |
| `Referrer`         | `referrer`          | `referrers()`         |
| `ScreenResolution` | `screen_resolution` | `screenResolutions()` |
| `Visitor`          | `visitor`           | `visitors()`          |

```php
use Siberfx\CodelabStats\Report;

CodelabStats::stats(Report::OperatingSystem, '2026-09-01', '2026-09-30');
CodelabStats::screenResolutions('2026-09-01', '2026-09-30', ['per_page' => 25]);
CodelabStats::pages('2026-09-01', '2026-09-30', ['search' => '/blog', 'search_by' => 'value']);
```

Options accepted by the API:

| Option      | Values                     | Default |
| ----------- | -------------------------- | ------- |
| `search`    | any text                   | —       |
| `search_by` | `value`                    | —       |
| `sort_by`   | `count`, `value`           | `count` |
| `sort`      | `desc`, `asc`              | `desc`  |
| `per_page`  | `10`, `25`, `50`, `100`    | `10`    |
| `page`      | page number                | `1`     |

These values are also available as `Report::SEARCH_BY`, `Report::SORT_BY`, `Report::SORT` and
`Report::PER_PAGE`.

### Typed responses

Every array method has a typed twin that returns a read-only object instead:

| Array method | Typed method    | Returns                         |
| ------------ | --------------- | ------------------------------- |
| `stats()`    | `report()`      | `Data\StatsReport` (of `Data\Row`) |
| `summary()`  | `dashboard()`   | `Data\DashboardSummary`         |
| `websites()` | `websiteList()` | `Data\WebsiteList` (of `Data\Website`) |

```php
$report = CodelabStats::report(Report::Page, '2026-09-01', '2026-09-30', ['per_page' => 25]);

foreach ($report as $row) {
    echo "{$row->value}: {$row->count}";   // Row has string $value and int $count
}

$report->total();     // sum of the counts
$report->raw;         // the response body as the API sent it

$dashboard = CodelabStats::dashboard('2026-09-01', now());
$dashboard->pageviews;           // int
$dashboard->countries[0]->value; // 'NL'

CodelabStats::websiteList()->find(13)?->domain;
```

They're the same calls with the same caching; only the return type differs. The array methods are
unchanged, so you can switch one call at a time. Each object has `toArray()` and serializes to JSON:
`StatsReport` and `WebsiteList` give back the raw body, `DashboardSummary` the same shape as
`summary()`.

### From the command line

Check any report for a site without writing code:

```bash
php artisan codelab-stats:stats country                       # last 30 days, top 10
php artisan codelab-stats:stats page --from=2026-09-01 --to=2026-09-30 --per-page=25
php artisan codelab-stats:stats referrer --website=14 --search=google
php artisan codelab-stats:stats pageview --sort-by=value --sort=asc --per-page=100
```

```
+-------+-------+
| Value | Count |
+-------+-------+
| NL    | 320   |
| DE    | 112   |
+-------+-------+
```

### Health check

Check that the package is set up correctly, for example after a deploy:

```bash
php artisan codelab-stats:check
```

```
  Config ........................................................ OK valid
  API key ............................................ OK accepted, 2 websites
  Website ................................................... OK 13 is readable
  Cache ............................................ OK read and write work
```

It checks the config (invalid and missing values, plus warnings such as an inline key in
production), that CodeLabs accepts the API key, that the key can read your website, and that the
cache store can write, read and delete. It exits with **1** when any check fails, so you can use
it in CI/CD or a deploy script.

To keep an eye on it, use watch mode:

```bash
php artisan codelab-stats:check --watch --interval=300   # every 5 minutes, until stopped
php artisan codelab-stats:check --watch --times=3        # three checks, 60 seconds apart
```

### Several websites

```php
CodelabStats::forWebsite(14)->summary('2026-09-01', '2026-09-30');
```

### Dependency injection

```php
use Siberfx\CodelabStats\CodelabStats;

public function __invoke(CodelabStats $stats)
{
    return $stats->summary(now()->subDays(29), now());
}
```

### Errors

When the API answers with a 4xx or 5xx, the client throws `Illuminate\Http\Client\RequestException`,
and nothing is cached. A missing key or website ID throws
`Siberfx\CodelabStats\Exceptions\MissingConfiguration`.

If the cache store itself fails (Redis is down, for example), the client logs a warning and fetches
live from CodeLabs instead of failing.

### Circuit breaker

When CodeLabs is down, every page that shows stats would otherwise wait for a timeout and hit the
struggling API again. Turn on the circuit breaker to pause calls after repeated failures:

```dotenv
CODELAB_STATS_CIRCUIT_BREAKER=true
CODELAB_STATS_CIRCUIT_THRESHOLD=5   # failures in a row before it opens
CODELAB_STATS_CIRCUIT_COOLDOWN=60   # seconds to pause
```

5xx and 429 responses and connection errors count as failures; any other answer resets the count.
While the circuit is open, calls throw `Siberfx\CodelabStats\Exceptions\CircuitOpen` (its
`retryAfter` property holds the seconds left) without reaching CodeLabs, and a warning is logged
when it opens. After the cooldown one call is let through: if it succeeds the circuit closes, if it
fails it opens again straight away. The state is kept in the package's cache store, so all workers
share it.

### Audit log

To keep a record of who read your analytics, turn on the audit log:

```dotenv
CODELAB_STATS_AUDIT=true
CODELAB_STATS_AUDIT_CHANNEL=analytics-audit   # a channel from config/logging.php; empty = default channel
```

Every call to CodeLabs is logged as `CodeLabs Analytics API call` with the endpoint, website ID,
report, range, other options, status (or `connection_error`) and duration in milliseconds. Cache
hits don't reach CodeLabs and aren't logged. Every request to the JSON routes is logged as
`CodeLabs Analytics route request` with the route name, user ID, IP address, validated query and
response status. The API key is never logged.

## JSON routes (optional)

For a JavaScript dashboard, turn on the built-in endpoints:

```dotenv
CODELAB_STATS_ROUTES=true
```

| Method | URI                                                     | Returns             |
| ------ | ------------------------------------------------------- | ------------------- |
| GET    | `/codelab-stats/summary?from=2026-09-01&to=2026-09-30`   | the summary above   |
| GET    | `/codelab-stats/stats?name=page&from=…&to=…&per_page=20` | one raw report      |

The stats route forwards only `search`, `search_by`, `sort_by`, `sort`, `per_page` and `page`
besides `name`, `from` and `to`. It checks them against the values in the table above. An unknown report or
an unsupported value gets a normal Laravel **422** and never reaches CodeLabs.

Both routes also limit the input: `page` may be at most **1000**, and `from` and `to` may be at most
**731 days** (two years) apart. Change the range cap with `CODELAB_STATS_MAX_RANGE_DAYS`, or set it
to `0` to remove it.

When CodeLabs fails, the routes answer **502** with a readable message and the API's own status and
body, so your front end can show what went wrong:

```json
{
    "message": "CodeLabs Analytics has no website 12 for this API key.",
    "upstream_status": 404,
    "upstream": { "message": "Resource not found.", "status": 404 }
}
```

A missing key or website ID answers **503**, and so does an open circuit breaker (with a
`Retry-After` header). The API's own status is never passed through as the
response status: a CodeLabs 401 would otherwise look like an expired session to your front end.

Both routes are read-only `GET` endpoints (`HEAD` too); any other method gets a **405**. They change
nothing, so CSRF does not apply to them. Should a write route ever be added, it must sit behind
CSRF protection (the `web` group) or token authentication.

### Rate limiting

Each user (or IP address, when nobody is signed in) may call the routes **60 times per minute**.
Further requests get a **429** until the minute is up, so a busy dashboard can't burn through your
CodeLabs quota or get your API key throttled. Change the limit, or turn it off with `0`:

```dotenv
CODELAB_STATS_RATE_LIMIT=120
```

The limiter is registered as `codelab-stats`, so you can redefine it with `RateLimiter::for()` in
your own service provider if you need different rules.

### Access

**These routes expose your analytics.** They use the `web` and `auth` middleware by default; tighten
that in `config/codelab-stats.php` (for example `['web', 'auth', 'can:view-analytics']`). You can
change the prefix and route names there too.

## Production checklist

Before you go live, go through this list:

1. **Keep the key out of the config cache.** Use `CODELAB_STATS_KEY_FILE` pointing at a secret file
   (see [Keeping the key out of the config cache](#keeping-the-key-out-of-the-config-cache)),
   especially if you run `php artisan config:cache` on a shared server.
2. **Use a read-only key and rotate it.** Create a key that can only read stats, rotate it on a
   schedule (every 90 days, for example) and right away when someone with access leaves. With
   `key_file` you can swap the file without redeploying.
3. **Lock down the routes, or leave them off.** They're off by default. If you turn them on, add an
   authorization check to the middleware, for example `['web', 'auth', 'can:view-analytics']`.
4. **Keep rate limiting on.** The default 60 requests per minute per user suits most dashboards;
   lower it if your CodeLabs plan has a tight quota.
5. **Use a shared cache store.** Point `CODELAB_STATS_CACHE_STORE` at Redis or Memcached so every
   server and worker shares the cache and the circuit breaker state. Give each app its own
   `CODELAB_STATS_CACHE_PREFIX` if they share a store.
6. **Turn on the circuit breaker** (`CODELAB_STATS_CIRCUIT_BREAKER=true`) so a CodeLabs outage doesn't
   slow every page down.
7. **Turn on the audit log** (`CODELAB_STATS_AUDIT=true`) with a dedicated channel if you need to know
   who read your analytics.
8. **Run the health check on deploy.** Add `php artisan codelab-stats:check` to your deploy script or
   CI/CD pipeline; it exits with 1 when something is wrong.
9. **Monitor the routes' status codes.** Alert on spikes of **502** (CodeLabs failing or rejecting
   the key), **503** (missing config or circuit open) and **429** (rate limit too tight, or abuse).
   Watch the log for `circuit breaker opened` warnings.
10. **Know how to report a problem.** See [SECURITY.md](SECURITY.md).

## Configuration

The package checks its config when Laravel boots. A value that is set but wrong (a `base_url` that
isn't an http(s) URL, a `timeout` of 0, a negative TTL or rate limit) throws
`Siberfx\CodelabStats\Exceptions\InvalidConfiguration`, which lists every problem at once. A
*missing* key or website ID does not stop Laravel from booting, so `composer install` and CI still
work before you configure the package; the client throws `MissingConfiguration` when it's used.

| Key                         | Env                               | Default                                 |
| --------------------------- | --------------------------------- | --------------------------------------- |
| `key`                       | `CODELAB_STATS_KEY`               | —                                       |
| `key_file`                  | `CODELAB_STATS_KEY_FILE`          | —                                       |
| `website_id`                | `CODELAB_STATS_WEBSITE_ID`        | —                                       |
| `base_url`                  | `CODELAB_STATS_BASE_URL`          | `https://analytics.code-labs.nl/api/v1` |
| `timeout`                   | `CODELAB_STATS_TIMEOUT`           | `10` seconds                            |
| `cache.enabled`             | `CODELAB_STATS_CACHE`             | `true`                                  |
| `cache.store`               | `CODELAB_STATS_CACHE_STORE`       | your default cache store                |
| `cache.prefix`              | `CODELAB_STATS_CACHE_PREFIX`      | `codelab-stats`                         |
| `cache.ttl.live`            | —                                 | `30` seconds                            |
| `cache.ttl.historical`      | —                                 | `300` seconds                           |
| `circuit_breaker.enabled`   | `CODELAB_STATS_CIRCUIT_BREAKER`   | `false`                                 |
| `circuit_breaker.threshold` | `CODELAB_STATS_CIRCUIT_THRESHOLD` | `5` failures in a row                   |
| `circuit_breaker.cooldown`  | `CODELAB_STATS_CIRCUIT_COOLDOWN`  | `60` seconds                            |
| `audit.enabled`             | `CODELAB_STATS_AUDIT`             | `false`                                 |
| `audit.channel`             | `CODELAB_STATS_AUDIT_CHANNEL`     | your default log channel                |
| `routes.enabled`            | `CODELAB_STATS_ROUTES`            | `false`                                 |
| `routes.middleware`         | —                                 | `['web', 'auth']`                       |
| `routes.rate_limit`         | `CODELAB_STATS_RATE_LIMIT`        | `60` requests per minute (`0` = off)    |
| `routes.max_range_days`     | `CODELAB_STATS_MAX_RANGE_DAYS`    | `731` days (`0` = no cap)               |

Cache keys look like `{prefix}:{websiteId}:{hash}`, where the hash covers the base URL, the report
and its options. If several apps share one cache store, give each its own `CODELAB_STATS_CACHE_PREFIX`.

## Testing

```bash
composer test      # Pest
composer analyse   # PHPStan (Larastan), level 6
composer lint      # fix code style with Pint (lint:check only reports)
composer check     # everything CI runs
```

In your own tests, fake the HTTP calls as usual:

```php
Http::fake(['analytics.code-labs.nl/*' => Http::response(['data' => []])]);
```

## Security

To report a vulnerability, follow [SECURITY.md](SECURITY.md). Please don't open a public issue.

## Changelog

See [CHANGELOG.md](CHANGELOG.md).

## License

MIT. See [LICENSE](LICENSE).
