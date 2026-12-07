<?php

namespace Siberfx\CodelabStats\Data;

use ArrayIterator;
use Countable;
use Illuminate\Contracts\Support\Arrayable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * A stats report: its rows as Row objects, plus the raw body for anything else
 * the API sends.
 *
 * @implements Arrayable<string, mixed>
 * @implements IteratorAggregate<int, Row>
 */
final readonly class StatsReport implements Arrayable, Countable, IteratorAggregate, JsonSerializable
{
    /**
     * @param  list<Row>  $rows
     * @param  array<string, mixed>  $raw  the response body as the API sent it
     */
    public function __construct(
        public array $rows,
        public array $raw = [],
    ) {}

    /** @param  array<string, mixed>  $body */
    public static function fromArray(array $body): self
    {
        $data = $body['data'] ?? [];

        return new self(Row::listFrom(is_array($data) ? $data : []), $body);
    }

    /** The sum of all counts on this page of rows. */
    public function total(): int
    {
        return array_sum(array_map(fn (Row $row): int => $row->count, $this->rows));
    }

    public function isEmpty(): bool
    {
        return $this->rows === [];
    }

    public function count(): int
    {
        return count($this->rows);
    }

    /** @return Traversable<int, Row> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->rows);
    }

    /** @return array<string, mixed> the raw body */
    public function toArray(): array
    {
        return $this->raw;
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return $this->raw;
    }
}
