<?php

namespace Siberfx\CodelabStats\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * The headline numbers summary() returns, as typed properties.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class DashboardSummary implements Arrayable, JsonSerializable
{
    /**
     * @param  list<Row>  $countries
     * @param  list<Row>  $pages
     * @param  list<Row>  $devices
     * @param  list<Row>  $referrers
     */
    public function __construct(
        public int $pageviews,
        public int $visitors,
        public array $countries,
        public array $pages,
        public array $devices,
        public array $referrers,
    ) {}

    /** @param  array<string, mixed>  $summary  the array summary() returns */
    public static function fromArray(array $summary): self
    {
        $rows = fn (string $key): array => Row::listFrom(is_array($summary[$key] ?? null) ? $summary[$key] : []);

        return new self(
            (int) ($summary['pageviews'] ?? 0),
            (int) ($summary['visitors'] ?? 0),
            $rows('countries'),
            $rows('pages'),
            $rows('devices'),
            $rows('referrers'),
        );
    }

    /** @return array{pageviews: int, visitors: int, countries: list<array{value: string, count: int}>, pages: list<array{value: string, count: int}>, devices: list<array{value: string, count: int}>, referrers: list<array{value: string, count: int}>} */
    public function toArray(): array
    {
        $rows = fn (array $rows): array => array_map(fn (Row $row): array => $row->toArray(), $rows);

        return [
            'pageviews' => $this->pageviews,
            'visitors' => $this->visitors,
            'countries' => $rows($this->countries),
            'pages' => $rows($this->pages),
            'devices' => $rows($this->devices),
            'referrers' => $rows($this->referrers),
        ];
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
