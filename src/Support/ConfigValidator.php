<?php

namespace Siberfx\CodelabStats\Support;

/**
 * Checks the `codelab-stats` config.
 *
 * - invalid():  values that are set but wrong. The service provider refuses to boot on these.
 * - missing():  required values that are not set. These only fail when the client is used
 *               (MissingConfiguration), so a fresh install or a CI run can still boot.
 * - warnings(): working but risky setups.
 */
class ConfigValidator
{
    /**
     * @param  array<string, mixed>  $config  the `codelab-stats` config array
     */
    public function __construct(
        private readonly array $config,
        private readonly bool $production = false,
    ) {}

    /** @return list<string> */
    public function invalid(): array
    {
        $errors = [];

        $baseUrl = $this->config['base_url'] ?? null;

        if ($baseUrl !== null && ! $this->isHttpUrl($baseUrl)) {
            $errors[] = 'base_url must be an http(s) URL, got '.$this->show($baseUrl).'. Check CODELAB_STATS_BASE_URL.';
        }

        if (! $this->isWholeNumber($this->config['timeout'] ?? 10, min: 1)) {
            $errors[] = 'timeout must be a whole number of seconds above 0, got '.$this->show($this->config['timeout']).'. Check CODELAB_STATS_TIMEOUT.';
        }

        foreach (['live', 'historical'] as $ttl) {
            $value = $this->config['cache']['ttl'][$ttl] ?? 0;

            if (! $this->isWholeNumber($value, min: 0)) {
                $errors[] = "cache.ttl.{$ttl} must be a whole number of seconds, 0 or more, got ".$this->show($value).'.';
            }
        }

        $rateLimit = $this->config['routes']['rate_limit'] ?? 0;

        if (! $this->isWholeNumber($rateLimit, min: 0)) {
            $errors[] = 'routes.rate_limit must be a whole number of requests per minute, 0 or more, got '.$this->show($rateLimit).'. Check CODELAB_STATS_RATE_LIMIT.';
        }

        $maxRange = $this->config['routes']['max_range_days'] ?? 0;

        if (! $this->isWholeNumber($maxRange, min: 0)) {
            $errors[] = 'routes.max_range_days must be a whole number of days, 0 or more, got '.$this->show($maxRange).'. Check CODELAB_STATS_MAX_RANGE_DAYS.';
        }

        foreach (['threshold' => 'CODELAB_STATS_CIRCUIT_THRESHOLD', 'cooldown' => 'CODELAB_STATS_CIRCUIT_COOLDOWN'] as $setting => $env) {
            $value = $this->config['circuit_breaker'][$setting] ?? 1;

            if (! $this->isWholeNumber($value, min: 1)) {
                $errors[] = "circuit_breaker.{$setting} must be a whole number above 0, got ".$this->show($value).". Check {$env}.";
            }
        }

        return $errors;
    }

    /** @return list<string> */
    public function missing(): array
    {
        $missing = [];

        if (! $this->hasApiKey()) {
            $missing[] = 'No API key. Set CODELAB_STATS_KEY or CODELAB_STATS_KEY_FILE.';
        }

        if (! $this->filled($this->config['website_id'] ?? null)) {
            $missing[] = 'No website ID. Set CODELAB_STATS_WEBSITE_ID (run codelab-stats:websites to find it).';
        }

        return $missing;
    }

    /** @return list<string> */
    public function warnings(): array
    {
        $warnings = [];
        $inlineKey = $this->filled($this->config['key'] ?? null);
        $keyFile = $this->filled($this->config['key_file'] ?? null);

        if ($inlineKey && $keyFile) {
            $warnings[] = 'Both CODELAB_STATS_KEY and CODELAB_STATS_KEY_FILE are set; the key file wins and CODELAB_STATS_KEY is ignored.';
        } elseif ($inlineKey && $this->production) {
            $warnings[] = 'The API key is set inline. `php artisan config:cache` stores it in plain text in bootstrap/cache/config.php; consider CODELAB_STATS_KEY_FILE.';
        }

        if (! str_starts_with((string) ($this->config['base_url'] ?? 'https://'), 'https://')) {
            $warnings[] = 'base_url does not use https, so the API key travels unencrypted.';
        }

        return $warnings;
    }

    /** Whether a key or a key file is configured (not whether the API accepts it). */
    public function hasApiKey(): bool
    {
        return $this->filled($this->config['key'] ?? null) || $this->filled($this->config['key_file'] ?? null);
    }

    private function isHttpUrl(mixed $value): bool
    {
        return is_string($value)
            && filter_var($value, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($value, PHP_URL_SCHEME)), ['http', 'https'], true);
    }

    private function isWholeNumber(mixed $value, int $min): bool
    {
        return (is_int($value) || (is_string($value) && ctype_digit($value))) && (int) $value >= $min;
    }

    private function filled(mixed $value): bool
    {
        return $value !== null && $value !== '';
    }

    private function show(mixed $value): string
    {
        return is_scalar($value) || $value === null ? var_export($value, true) : get_debug_type($value);
    }
}
