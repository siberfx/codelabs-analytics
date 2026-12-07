<?php

namespace Siberfx\CodelabStats\Data;

use ArrayIterator;
use Countable;
use Illuminate\Contracts\Support\Arrayable;
use IteratorAggregate;
use JsonSerializable;
use Traversable;

/**
 * The websites the API key can read, plus the raw body.
 *
 * @implements Arrayable<string, mixed>
 * @implements IteratorAggregate<int, Website>
 */
final readonly class WebsiteList implements Arrayable, Countable, IteratorAggregate, JsonSerializable
{
    /**
     * @param  list<Website>  $websites
     * @param  array<string, mixed>  $raw  the response body as the API sent it
     */
    public function __construct(
        public array $websites,
        public array $raw = [],
    ) {}

    /** @param  array<string, mixed>  $body */
    public static function fromArray(array $body): self
    {
        $data = $body['data'] ?? [];
        $sites = is_array($data) ? array_filter($data, is_array(...)) : [];

        return new self(array_values(array_map(Website::fromArray(...), $sites)), $body);
    }

    public function find(int|string $id): ?Website
    {
        foreach ($this->websites as $website) {
            if ((string) $website->id === (string) $id) {
                return $website;
            }
        }

        return null;
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_map(fn (Website $website): int => $website->id, $this->websites);
    }

    public function count(): int
    {
        return count($this->websites);
    }

    /** @return Traversable<int, Website> */
    public function getIterator(): Traversable
    {
        return new ArrayIterator($this->websites);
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
