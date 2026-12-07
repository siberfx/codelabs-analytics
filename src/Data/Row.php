<?php

namespace Siberfx\CodelabStats\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * One row of a report: the value (a country code, a path, a date, …) and its count.
 *
 * @implements Arrayable<string, string|int>
 */
final readonly class Row implements Arrayable, JsonSerializable
{
    public function __construct(
        public string $value,
        public int $count,
    ) {}

    /** @param  array<string, mixed>  $row */
    public static function fromArray(array $row): self
    {
        $value = $row['value'] ?? '';

        return new self(is_scalar($value) ? (string) $value : '', (int) ($row['count'] ?? 0));
    }

    /**
     * @param  array<mixed>  $rows
     * @return list<self>
     */
    public static function listFrom(array $rows): array
    {
        return array_values(array_map(self::fromArray(...), array_filter($rows, is_array(...))));
    }

    /** @return array{value: string, count: int} */
    public function toArray(): array
    {
        return ['value' => $this->value, 'count' => $this->count];
    }

    /** @return array{value: string, count: int} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
