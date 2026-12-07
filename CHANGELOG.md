# Changelog

All notable changes to `siberfx/codelab-stats` are documented here.
This project follows [Semantic Versioning](https://semver.org).

## [1.4.0] - 2026-12-07

Security and stability release. No breaking API changes; see "Changed" for the new defaults.

### Added

- `key_file` config (`CODELAB_STATS_KEY_FILE`): read the API key from a file, such as a Docker or Kubernetes secret, so `php artisan config:cache` stores only the path and never the key. It wins over `key`; a missing, unreadable or empty file throws `MissingConfiguration` naming the path.
- Rate limiting on the JSON routes: `routes.rate_limit` (`CODELAB_STATS_RATE_LIMIT`, default **60** requests per minute per user, or per IP for guests). Extra requests get a **429**; `0` turns the limiter off.
- Input limits on the JSON routes: `page` at most **1000**, and `from`/`to` at most `routes.max_range_days` (`CODELAB_STATS_MAX_RANGE_DAYS`, default **731**) days apart; `0` removes the cap. Anything over the limit gets a **422**.
- Config validation on boot. A `base_url` that isn't an http(s) URL, a `timeout` below 1, a negative or non-numeric cache TTL, rate limit or range cap, or a circuit breaker threshold or cooldown below 1 throws `InvalidConfiguration`, listing every problem. A missing key or website ID still fails only when the client is used, so fresh installs and CI keep booting.
- `Support\ConfigValidator`, which reports invalid values, missing values and risky setups (an inline key in production, a key and a key file both set, a plain-http base URL).
- `codelab-stats:check` Artisan command: checks the config, that the API key is accepted, that the key can read the configured website, and that the cache store works. Exits with 1 on failure. `--watch` repeats every `--interval` seconds (default 60); `--times` stops after that many checks.
- Optional circuit breaker (`circuit_breaker.enabled`, off by default): after `threshold` (5) 5xx, 429 or connection failures in a row, calls throw `CircuitOpen` for `cooldown` (60) seconds without reaching CodeLabs, and a warning is logged. The routes answer **503** with `Retry-After`; the commands print the message and exit with 1.
- Optional audit log (`audit.enabled`, off by default; `audit.channel` picks a log channel). Logs every CodeLabs call (endpoint, website, report, range, options, status, duration) and every route request (route, user ID, IP, query, status). The API key is never logged.
- Typed responses: `report()`, `dashboard()` and `websiteList()` return read-only `Data\StatsReport`, `Data\DashboardSummary` and `Data\WebsiteList` objects (with `Data\Row` and `Data\Website` items). The array methods are unchanged.
- `cache.prefix` can be set with `CODELAB_STATS_CACHE_PREFIX`, for apps that share a cache store.
- `SECURITY.md` with supported versions, private reporting channels, response times and the disclosure policy.
- README: a production checklist, sections for every new feature, and an aligned configuration table with every new key.

### Changed

- **New default:** if you had turned the JSON routes on, they are now rate-limited to 60 requests per minute per user. Set `CODELAB_STATS_RATE_LIMIT=0` to keep the old behaviour.
- **New default:** the routes now reject `page` above 1000 and ranges longer than 731 days.
- `summary()` fetches the reports that aren't cached in parallel (`Http::pool()`) instead of one after another, and caches the ones that succeed even when another fails. For the circuit breaker a summary counts as one call.
- When the cache store fails on read or write, the client logs a warning and fetches live from CodeLabs instead of throwing.
- Cache keys now include the website ID: `{prefix}:{websiteId}:{hash}`. Entries cached by 1.3.0 are not reused; they expire on their own.
- `summary()` ignores malformed rows instead of failing on them.
- `codelab-stats:websites` reports an unreachable API instead of crashing.

### Development

- Static analysis with PHPStan (Larastan) at level 6, and code style with Laravel Pint (Laravel preset). New scripts: `composer analyse`, `composer lint`, `composer lint:check` and `composer check` (all three plus the tests). A new GitHub Actions workflow runs Pint and PHPStan.
- 136 tests (up from 53), covering edge cases (timeouts and CodeLabs 5xx errors on the routes, a broken cache store, empty summaries, string website IDs) and checking that the routes answer `GET`/`HEAD` only.

## [1.3.0] - 2026-10-28

### Removed

- **Breaking:** PHP 8.3 and 8.4 support. The package now requires PHP 8.5 or later, and CI runs on 8.5 only.

### Changed

- Updated dependencies to their latest versions within the supported ranges (`laravel/framework` 13.39, `orchestra/testbench-core` 11.6).

## [1.2.0] - 2026-09-24

### Added

- `Report` enum with all 14 reports: `browser`, `campaign`, `city`, `continent`, `country`, `device`, `event`, `language`, `operating_system`, `page`, `pageview`, `referrer`, `screen_resolution` and `visitor`. It also includes the allowed option values (`SEARCH_BY`, `SORT_BY`, `SORT`, `PER_PAGE`).
- `stats()` accepts a `Report` case as well as a string.
- One shortcut per report: `browsers()`, `campaigns()`, `cities()`, `continents()`, `countries()`, `devices()`, `events()`, `languages()`, `operatingSystems()`, `pages()`, `pageviews()`, `referrers()`, `screenResolutions()`, `visitors()`.
- `codelab-stats:stats {name}` Artisan command with `--from`, `--to`, `--website`, `--search`, `--sort-by`, `--sort` and `--per-page`.

### Changed

- The stats route validates `name`, `search_by`, `sort_by`, `sort`, `per_page` and `page` against the values the API accepts. Invalid input now gets a local **422** instead of a **502** carrying CodeLabs' validation error. This also rejects page sizes other than 10, 25, 50 and 100.
- `illuminate/validation` is now a declared dependency. The routes already used it.

## [1.1.0] - 2026-09-24

### Changed

- The JSON routes answer CodeLabs failures with **502** and a readable `message` (plus `upstream_status` and `upstream`), instead of passing the API's status through. A CodeLabs 401 used to reach the browser as a 401, which front ends read as an expired session, and a 404 as a missing route. If you checked for the passed-through status, check `upstream_status` instead.
- A missing key or website ID on the routes answers **503** with the configuration hint, instead of a 500.
- An unreachable API answers **502** instead of a 500.

## [1.0.0] - 2026-09-24

### Added

- `CodelabStats` client with `stats()`, `summary()`, `websites()` and `forWebsite()`.
- Caching with a short TTL for ranges that reach today and a longer one for past ranges. Failed requests are not cached.
- Optional JSON routes (`/codelab-stats/summary`, `/codelab-stats/stats`), off by default.
- `codelab-stats:websites` Artisan command to list website IDs.
- Laravel 12 and 13 support.
