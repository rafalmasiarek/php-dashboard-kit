<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache\Fixtures;

use rafalmasiarek\DashboardKit\Cache\Driver\ArrayQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface;

/**
 * In-memory cache driver that records every set() call for assertions.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache\Fixtures
 *
 * @since 6.1.1
 */
final class RecordingQueryCacheDriver implements QueryCacheDriverInterface
{
    /**
     * Driver that actually stores entries.
     *
     * @var ArrayQueryCacheDriver
     */
    private ArrayQueryCacheDriver $inner;

    /**
     * Tags passed to each set() call, in call order.
     *
     * @var list<list<string>>
     */
    public array $stored = [];

    /**
     * Number of get() calls that returned an entry.
     *
     * @var int
     */
    public int $hits = 0;

    /**
     * Creates the driver with an empty in-memory store.
     *
     * @since 6.1.1
     */
    public function __construct()
    {
        $this->inner = new ArrayQueryCacheDriver();
    }

    /**
     * Retrieves cached rows from the in-memory store and counts hits.
     *
     * @since 6.1.1
     *
     * @param string $key Cache key.
     *
     * @return array<mixed>|null Cached rows, or null on miss.
     */
    public function get(string $key): ?array
    {
        $entry = $this->inner->get($key);
        if ($entry !== null) {
            $this->hits++;
        }

        return $entry;
    }

    /**
     * Stores rows and records the tags they were stored under.
     *
     * @since 6.1.1
     *
     * @param string       $key  Cache key.
     * @param array<mixed> $rows Rows to store.
     * @param int          $ttl  Time to live in seconds.
     * @param string       ...$tags Table tags of the entry.
     *
     * @return void
     */
    public function set(string $key, array $rows, int $ttl, string ...$tags): void
    {
        $this->stored[] = array_values($tags);
        $this->inner->set($key, $rows, $ttl, ...$tags);
    }

    /**
     * Removes entries carrying any of the given tags.
     *
     * @since 6.1.1
     *
     * @param string ...$tags Table tags to invalidate.
     *
     * @return void
     */
    public function invalidate(string ...$tags): void
    {
        $this->inner->invalidate(...$tags);
    }

    /**
     * Removes all entries.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function flush(): void
    {
        $this->inner->flush();
    }
}
