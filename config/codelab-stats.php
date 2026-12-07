<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Credentials
    |--------------------------------------------------------------------------
    |
    | Create an API key in your CodeLabs Analytics account. The website ID is
    | the numeric ID of the site to report on — run
    | `php artisan codelab-stats:websites` to list the ones your key can see.
    | To keep the key out of `bootstrap/cache/config.php` (written by
    | `php artisan config:cache`), point `key_file` at a file that holds only
    | the key, e.g. a Docker or Kubernetes secret. When set, it wins over
    | `key`, and only its path ends up in the cached config.
    |
    */

    'key' => env('CODELAB_STATS_KEY'),

    'key_file' => env('CODELAB_STATS_KEY_FILE'),

    'website_id' => env('CODELAB_STATS_WEBSITE_ID'),

    'base_url' => env('CODELAB_STATS_BASE_URL', 'https://analytics.code-labs.nl/api/v1'),

    'timeout' => (int) env('CODELAB_STATS_TIMEOUT', 10),

    /*
    |--------------------------------------------------------------------------
    | Caching
    |--------------------------------------------------------------------------
    |
    | Successful responses are cached. A range that ends today (or later) is
    | still changing, so it gets the short "live" TTL; a range entirely in the
    | past gets the "historical" TTL. Failed requests are never cached.
    |
    | Keys look like `{prefix}:{websiteId}:{hash}`. Change the prefix when
    | several apps share one cache store.
    |
    */

    'cache' => [
        'enabled' => (bool) env('CODELAB_STATS_CACHE', true),
        'store' => env('CODELAB_STATS_CACHE_STORE'),
        'prefix' => env('CODELAB_STATS_CACHE_PREFIX', 'codelab-stats'),
        'ttl' => [
            'live' => 30,
            'historical' => 300,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Circuit breaker
    |--------------------------------------------------------------------------
    |
    | When CodeLabs keeps failing (5xx, 429 or unreachable), stop calling it
    | for a while instead of hammering it. After `threshold` failures in a row,
    | calls throw CircuitOpen for `cooldown` seconds without reaching the API.
    |
    */

    'circuit_breaker' => [
        'enabled' => (bool) env('CODELAB_STATS_CIRCUIT_BREAKER', false),
        'threshold' => (int) env('CODELAB_STATS_CIRCUIT_THRESHOLD', 5),
        'cooldown' => (int) env('CODELAB_STATS_CIRCUIT_COOLDOWN', 60),
    ],

    /*
    |--------------------------------------------------------------------------
    | Audit log
    |--------------------------------------------------------------------------
    |
    | Log every call to CodeLabs (endpoint, website, report, range, status,
    | duration) and every request to the JSON routes (route, user ID, IP,
    | query, status). Point `channel` at a dedicated channel from
    | config/logging.php, or leave it null for the default channel. The API
    | key is never logged.
    |
    */

    'audit' => [
        'enabled' => (bool) env('CODELAB_STATS_AUDIT', false),
        'channel' => env('CODELAB_STATS_AUDIT_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | JSON routes
    |--------------------------------------------------------------------------
    |
    | Optional read-only endpoints for a front-end dashboard:
    |   GET /{prefix}/summary?from=Y-m-d&to=Y-m-d
    |   GET /{prefix}/stats?name=page&from=Y-m-d&to=Y-m-d
    |
    | They expose your analytics, so they are off by default and sit behind
    | the given middleware when enabled.
    |
    | `rate_limit` caps requests per minute for each user (or IP address when
    | nobody is signed in), so a busy dashboard cannot burn through your
    | CodeLabs quota. Set it to 0 to turn the limiter off.
    |
    | `max_range_days` caps how far apart `from` and `to` may be (0 = no cap).
    |
    */

    'routes' => [
        'enabled' => (bool) env('CODELAB_STATS_ROUTES', false),
        'prefix' => env('CODELAB_STATS_CACHE_PREFIX', 'codelab-stats'),
        'middleware' => ['web', 'auth'],
        'name' => 'codelab-stats.',
        'rate_limit' => (int) env('CODELAB_STATS_RATE_LIMIT', 60),
        'max_range_days' => (int) env('CODELAB_STATS_MAX_RANGE_DAYS', 731),
    ],

];
