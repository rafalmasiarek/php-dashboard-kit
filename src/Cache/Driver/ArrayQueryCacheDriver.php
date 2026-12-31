<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache\Driver;

use Psr\Clock\ClockInterface;
use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface;
use rafalmasiarek\DashboardKit\Utils\SystemClock;

/**
 * In-memory cache driver scoped to the current process.
 *
 * Entries and versions vanish when the process ends and are not shared with
 * other processes, so a write in another process does not invalidate this one.
 * Suitable for tests and single-process CLI tools only.
 *
 * @api
 *
 * @package rafalmasiarek\DashboardKit\Cache\Driver
 */
final class ArrayQueryCacheDriver implements QueryCacheDriverInterface
{
    /**
     * Stored entries keyed by cache key.
     *
     * @var array<string, array{payload: array<mixed>, expires_at: int}>
     */
    private array $entries = [];

    /**
     * Version per table name.
     *
     * @var array<string, int>
     */
    private array $versions = [];

    /**
     * Clock deciding expiry.
     *
     * @var ClockInterface
     */
    private ClockInterface $clock;

    /**
     * @param ClockInterface|null $clock Clock deciding expiry. Defaults to SystemClock.
     */
    public function __construct(?ClockInterface $clock = null)
    {
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * Retrieves a non-expired entry.
     *
     * @param string $key Cache key.
     *
     * @return array<mixed>|null
     */
    public function get(string $key): ?array
    {
        $entry = $this->entries[$key] ?? null;

        if ($entry === null || $this->now() >= $entry['expires_at']) {
            return null;
        }

        return $entry['payload'];
    }

    /**
     * Stores an entry.
     *
     * @param string       $key     Cache key.
     * @param array<mixed> $payload Result set.
     * @param int          $ttl     Time-to-live in seconds.
     *
     * @return void
     */
    public function set(string $key, array $payload, int $ttl): void
    {
        $this->entries[$key] = ['payload' => $payload, 'expires_at' => $this->now() + $ttl];
    }

    /**
     * Returns the version of each table.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return array<string, int>
     */
    public function versions(string ...$tables): array
    {
        $versions = [];
        foreach ($tables as $table) {
            $versions[$table] = $this->versions[$table] ?? 0;
        }

        return $versions;
    }

    /**
     * Increments the version of each table.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return void
     */
    public function bump(string ...$tables): void
    {
        foreach (array_unique($tables) as $table) {
            $this->versions[$table] = ($this->versions[$table] ?? 0) + 1;
        }
    }

    /**
     * Removes every entry; versions are kept.
     *
     * @return void
     */
    public function flush(): void
    {
        $this->entries = [];
    }

    /**
     * Removes expired entries.
     *
     * @since 6.1.1
     *
     * @return int Number of entries removed.
     */
    public function prune(): int
    {
        $now    = $this->now();
        $before = count($this->entries);

        $this->entries = array_filter($this->entries, static fn(array $entry): bool => $entry['expires_at'] > $now);

        return $before - count($this->entries);
    }

    /**
     * Returns the current Unix time from the clock.
     *
     * @return int
     */
    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
