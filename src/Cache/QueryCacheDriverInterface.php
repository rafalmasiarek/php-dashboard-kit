<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache;

/**
 * Storage contract for the transparent query cache, using per-table version counters.
 *
 * CachingStatement reads the current version of every table a SELECT touches
 * before running it and embeds those versions in the cache key. Every write to
 * a table bumps its version, so entries stored under older versions become
 * unreachable: a result computed before a write can never be served after it,
 * even when the read and the write race. Unreachable entries simply expire.
 *
 * Implementations must guarantee:
 *   - bump() increments atomically: concurrent bumps of one table never lose an increment;
 *   - versions never decrease, including across flush();
 *   - state is shared by every process using the cache (web and CLI), or the
 *     driver is documented as per-process only;
 *   - no statement is ever executed on the application connection the cache
 *     serves: the cache's own queries would change connection state such as
 *     lastInsertId() between the application's statements.
 *
 * A driver may throw on storage failure; CachingStatement and CachingPdo then
 * bypass the cache instead of failing the application query.
 *
 * @api
 *
 * @package rafalmasiarek\DashboardKit\Cache
 */
interface QueryCacheDriverInterface
{
    /**
     * Retrieves a cached result set by key.
     *
     * @param  string     $key Cache key produced by CachingStatement.
     * @return array<mixed>|null Cached payload, or null when absent or expired.
     */
    public function get(string $key): ?array;

    /**
     * Stores a result set under the given key, overwriting any existing entry.
     *
     * @since 6.1.1
     *
     * @param string       $key     Cache key.
     * @param array<mixed> $payload Result set in CachingStatement's canonical form.
     * @param int          $ttl     Time-to-live in seconds.
     *
     * @return void
     */
    public function set(string $key, array $payload, int $ttl): void;

    /**
     * Returns the current version of each given table.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return array<string, int> Version per table; 0 for a table never written.
     */
    public function versions(string ...$tables): array;

    /**
     * Atomically increments the version of each given table.
     *
     * Called after every write outside a transaction, and once per transaction
     * on commit with all tables written during it.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return void
     */
    public function bump(string ...$tables): void;

    /**
     * Removes every cached entry; table versions are kept.
     *
     * @return void
     */
    public function flush(): void;

    /**
     * Removes expired entries.
     *
     * @since 6.1.1
     *
     * @return int Number of entries removed.
     */
    public function prune(): int;
}
