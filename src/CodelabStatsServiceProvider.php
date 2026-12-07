<?php

namespace Siberfx\CodelabStats;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Psr\Log\LoggerInterface;
use Siberfx\CodelabStats\Console\CheckCommand;
use Siberfx\CodelabStats\Console\ListWebsitesCommand;
use Siberfx\CodelabStats\Console\StatsCommand;
use Siberfx\CodelabStats\Exceptions\InvalidConfiguration;
use Siberfx\CodelabStats\Http\Controllers\StatsController;
use Siberfx\CodelabStats\Support\AuditLog;
use Siberfx\CodelabStats\Support\ConfigValidator;

class CodelabStatsServiceProvider extends ServiceProvider
{
    /** Name of the rate limiter applied to the JSON routes. */
    public const string RATE_LIMITER = 'codelab-stats';

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/codelab-stats.php', 'codelab-stats');

        // Not a singleton: config changes made at runtime are picked up on the next resolve.
        $this->app->bind(CodelabStats::class, fn ($app) => new CodelabStats(
            $app->make(HttpFactory::class),
            $app->make(CacheFactory::class)->store($app['config']->get('codelab-stats.cache.store')),
            $app['config']->get('codelab-stats'),
            null,
            $app->make(LoggerInterface::class),
            $app->make(AuditLog::class),
        ));

        $this->app->bind(AuditLog::class, function ($app) {
            $audit = (array) $app['config']->get('codelab-stats.audit', []);

            if (! ($audit['enabled'] ?? false)) {
                return new AuditLog;
            }

            $channel = $audit['channel'] ?? null;

            return new AuditLog($channel ? $app['log']->channel($channel) : $app->make(LoggerInterface::class));
        });
    }

    public function boot(): void
    {
        $this->validateConfig();

        if ($this->app->runningInConsole()) {
            $this->publishes([
                __DIR__.'/../config/codelab-stats.php' => config_path('codelab-stats.php'),
            ], 'codelab-stats-config');

            $this->commands([CheckCommand::class, ListWebsitesCommand::class, StatsCommand::class]);
        }

        $this->registerRoutes();
    }

    /**
     * Fails fast on values that are set but wrong (a malformed URL, a zero timeout, …).
     * A missing key or website ID is not checked here, so artisan still runs on a fresh
     * install; the client throws MissingConfiguration when it is used, and
     * `codelab-stats:check` reports it.
     *
     * @throws InvalidConfiguration
     */
    public function validateConfig(): void
    {
        $errors = (new ConfigValidator((array) $this->app['config']->get('codelab-stats', [])))->invalid();

        if ($errors !== []) {
            throw InvalidConfiguration::because($errors);
        }
    }

    private function registerRoutes(): void
    {
        $routes = $this->app['config']->get('codelab-stats.routes', []);

        if (! ($routes['enabled'] ?? false) || $this->app->routesAreCached()) {
            return;
        }

        $middleware = (array) ($routes['middleware'] ?? ['web', 'auth']);
        $perMinute = (int) ($routes['rate_limit'] ?? 60);

        if ($perMinute > 0) {
            RateLimiter::for(self::RATE_LIMITER, fn (Request $request) => Limit::perMinute($perMinute)
                ->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

            $middleware[] = ThrottleRequests::class.':'.self::RATE_LIMITER;
        }

        Route::prefix($routes['prefix'] ?? 'codelab-stats')
            ->middleware($middleware)
            ->name($routes['name'] ?? 'codelab-stats.')
            ->group(function (): void {
                Route::get('summary', [StatsController::class, 'summary'])->name('summary');
                Route::get('stats', [StatsController::class, 'stats'])->name('stats');
            });
    }
}
