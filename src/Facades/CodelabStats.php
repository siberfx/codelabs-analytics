<?php

namespace Siberfx\CodelabStats\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Siberfx\CodelabStats\CodelabStats forWebsite(int|string $websiteId)
 * @method static string websiteId()
 * @method static array<string, mixed> websites(array<string, mixed> $params = [])
 * @method static array<string, mixed> stats(\Siberfx\CodelabStats\Report|string $name, \DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array{pageviews: int, visitors: int, countries: array<int, array<string, mixed>>, pages: array<int, array<string, mixed>>, devices: array<int, array<string, mixed>>, referrers: array<int, array<string, mixed>>} summary(\DateTimeInterface|string $from, \DateTimeInterface|string $to)
 * @method static array<string, mixed> browsers(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> campaigns(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> cities(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> continents(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> countries(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> devices(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> events(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> languages(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> operatingSystems(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> pages(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> pageviews(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> referrers(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> screenResolutions(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static array<string, mixed> visitors(\DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static \Siberfx\CodelabStats\Data\StatsReport report(\Siberfx\CodelabStats\Report|string $name, \DateTimeInterface|string $from, \DateTimeInterface|string $to, array<string, mixed> $params = [])
 * @method static \Siberfx\CodelabStats\Data\DashboardSummary dashboard(\DateTimeInterface|string $from, \DateTimeInterface|string $to)
 * @method static \Siberfx\CodelabStats\Data\WebsiteList websiteList(array<string, mixed> $params = [])
 *
 * @see \Siberfx\CodelabStats\CodelabStats
 */
class CodelabStats extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Siberfx\CodelabStats\CodelabStats::class;
    }
}
