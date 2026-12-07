<?php

namespace Siberfx\CodelabStats\Tests\Support;

use Illuminate\Contracts\Cache\Store;
use RuntimeException;

/** A cache store that is down: every call throws. */
class BrokenStore implements Store
{
    public function get($key)
    {
        throw new RuntimeException('Redis is down');
    }

    public function many(array $keys)
    {
        throw new RuntimeException('Redis is down');
    }

    public function put($key, $value, $seconds)
    {
        throw new RuntimeException('Redis is down');
    }

    public function putMany(array $values, $seconds)
    {
        throw new RuntimeException('Redis is down');
    }

    public function increment($key, $value = 1)
    {
        throw new RuntimeException('Redis is down');
    }

    public function decrement($key, $value = 1)
    {
        throw new RuntimeException('Redis is down');
    }

    public function forever($key, $value)
    {
        throw new RuntimeException('Redis is down');
    }

    public function touch($key, $seconds)
    {
        throw new RuntimeException('Redis is down');
    }

    public function forget($key)
    {
        throw new RuntimeException('Redis is down');
    }

    public function flush()
    {
        throw new RuntimeException('Redis is down');
    }

    public function getPrefix()
    {
        return '';
    }
}
