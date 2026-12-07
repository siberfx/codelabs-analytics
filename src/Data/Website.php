<?php

namespace Siberfx\CodelabStats\Data;

use Illuminate\Contracts\Support\Arrayable;
use JsonSerializable;

/**
 * A website the API key can read.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class Website implements Arrayable, JsonSerializable
{
    public function __construct(
        public int $id,
        public string $domain,
        public ?string $createdAt = null,
    ) {}

    /** @param  array<string, mixed>  $site */
    public static function fromArray(array $site): self
    {
        $domain = $site['domain'] ?? '';
        $created = $site['created_at'] ?? null;

        return new self(
            (int) ($site['id'] ?? 0),
            is_string($domain) ? $domain : '',
            is_string($created) ? $created : null,
        );
    }

    /** @return array{id: int, domain: string, created_at: string|null} */
    public function toArray(): array
    {
        return ['id' => $this->id, 'domain' => $this->domain, 'created_at' => $this->createdAt];
    }

    /** @return array{id: int, domain: string, created_at: string|null} */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
