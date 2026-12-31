<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache\Driver;

use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface;

/**
 * Cache driver that stores nothing: every lookup is a miss.
 *
 * @api
 *
 * @package rafalmasiarek\DashboardKit\Cache\Driver
 */
final class NullQueryCacheDriver implements QueryCacheDriverInterface
{
    /**
     * Always misses.
     *
     * @param string $key Cache key.
     *
     * @return array<mixed>|null Always null.
     */
    public function get(string $key): ?array
    {
        return null;
    }

    /**
     * Discards the result set.
     *
     * @param string       $key     Cache key.
     * @param array<mixed> $payload Result set.
     * @param int          $ttl     Time-to-live in seconds.
     *
     * @return void
     */
    public function set(string $key, array $payload, int $ttl): void
    {
    }

    /**
     * Reports every table at version 0.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return array<string, int>
     */
    public function versions(string ...$tables): array
    {
        return array_fill_keys($tables, 0);
    }

    /**
     * Does nothing: no entry can be stale.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return void
     */
    public function bump(string ...$tables): void
    {
    }

    /**
     * Does nothing.
     *
     * @return void
     */
    public function flush(): void
    {
    }

    /**
     * Does nothing.
     *
     * @since 6.1.1
     *
     * @return int Always 0.
     */
    public function prune(): int
    {
        return 0;
    }
}
