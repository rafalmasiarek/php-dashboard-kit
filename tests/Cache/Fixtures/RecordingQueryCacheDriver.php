<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache\Fixtures;

use Closure;
use RuntimeException;
use rafalmasiarek\DashboardKit\Cache\Driver\ArrayQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface;

/**
 * In-memory cache driver that records calls, can inject a hook before storing,
 * and can simulate a storage outage.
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
     * @var QueryCacheDriverInterface
     */
    private QueryCacheDriverInterface $inner;

    /**
     * Keys passed to set(), in call order.
     *
     * @var list<string>
     */
    public array $stored = [];

    /**
     * Tables passed to each versions() call, in call order.
     *
     * @var list<list<string>>
     */
    public array $versionLookups = [];

    /**
     * Tables passed to each bump() call, in call order.
     *
     * @var list<list<string>>
     */
    public array $bumps = [];

    /**
     * Number of get() calls that returned an entry.
     *
     * @var int
     */
    public int $hits = 0;

    /**
     * When true, every method throws as if the storage were unreachable.
     *
     * @var bool
     */
    public bool $failing = false;

    /**
     * Callback run once, right before the next set() stores its entry.
     *
     * @var (Closure(): void)|null
     */
    public ?Closure $beforeNextSet = null;

    /**
     * Creates the driver, optionally decorating a given one.
     *
     * @since 6.1.1
     *
     * @param QueryCacheDriverInterface|null $inner Driver to decorate. Defaults to a new ArrayQueryCacheDriver.
     */
    public function __construct(?QueryCacheDriverInterface $inner = null)
    {
        $this->inner = $inner ?? new ArrayQueryCacheDriver();
    }

    /**
     * Retrieves an entry and counts hits.
     *
     * @since 6.1.1
     *
     * @param string $key Cache key.
     *
     * @return array<mixed>|null
     *
     * @throws RuntimeException When simulating an outage.
     */
    public function get(string $key): ?array
    {
        $this->failIfOutage();
        $entry = $this->inner->get($key);
        if ($entry !== null) {
            $this->hits++;
        }

        return $entry;
    }

    /**
     * Stores an entry after running the pending hook, if any.
     *
     * @since 6.1.1
     *
     * @param string       $key     Cache key.
     * @param array<mixed> $payload Result set.
     * @param int          $ttl     Time-to-live in seconds.
     *
     * @return void
     *
     * @throws RuntimeException When simulating an outage.
     */
    public function set(string $key, array $payload, int $ttl): void
    {
        $this->failIfOutage();
        if ($this->beforeNextSet !== null) {
            $hook                = $this->beforeNextSet;
            $this->beforeNextSet = null;
            $hook();
        }

        $this->stored[] = $key;
        $this->inner->set($key, $payload, $ttl);
    }

    /**
     * Returns table versions and records the lookup.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return array<string, int>
     *
     * @throws RuntimeException When simulating an outage.
     */
    public function versions(string ...$tables): array
    {
        $this->failIfOutage();
        $this->versionLookups[] = array_values($tables);

        return $this->inner->versions(...$tables);
    }

    /**
     * Bumps table versions and records the call.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return void
     *
     * @throws RuntimeException When simulating an outage.
     */
    public function bump(string ...$tables): void
    {
        $this->failIfOutage();
        $this->bumps[] = array_values($tables);
        $this->inner->bump(...$tables);
    }

    /**
     * Removes all entries.
     *
     * @since 6.1.1
     *
     * @return void
     *
     * @throws RuntimeException When simulating an outage.
     */
    public function flush(): void
    {
        $this->failIfOutage();
        $this->inner->flush();
    }

    /**
     * Removes expired entries.
     *
     * @since 6.1.1
     *
     * @return int
     *
     * @throws RuntimeException When simulating an outage.
     */
    public function prune(): int
    {
        $this->failIfOutage();

        return $this->inner->prune();
    }

    /**
     * Throws when an outage is being simulated.
     *
     * @return void
     *
     * @throws RuntimeException When $failing is true.
     */
    private function failIfOutage(): void
    {
        if ($this->failing) {
            throw new RuntimeException('Cache storage unavailable.');
        }
    }
}
