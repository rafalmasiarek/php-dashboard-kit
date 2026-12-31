<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache\Driver;

use PHPUnit\Framework\TestCase;
use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface;
use rafalmasiarek\DashboardKit\Tests\Cache\Fixtures\FrozenClock;

/**
 * Behaviour every storing QueryCacheDriverInterface implementation must provide.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache\Driver
 *
 * @since 6.1.1
 */
abstract class QueryCacheDriverContractTestCase extends TestCase
{
    /**
     * Clock driving expiry in the driver under test.
     *
     * @var FrozenClock
     */
    protected FrozenClock $clock;

    /**
     * Driver under test.
     *
     * @var QueryCacheDriverInterface
     */
    protected QueryCacheDriverInterface $driver;

    /**
     * Creates the driver under test.
     *
     * @since 6.1.1
     *
     * @param FrozenClock $clock Clock the driver must use.
     *
     * @return QueryCacheDriverInterface
     */
    abstract protected function createDriver(FrozenClock $clock): QueryCacheDriverInterface;

    /**
     * Creates a fresh driver with a frozen clock.
     *
     * @since 6.1.1
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->clock  = new FrozenClock();
        $this->driver = $this->createDriver($this->clock);
    }

    /**
     * Asserts a stored payload is returned unchanged.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testStoredPayloadRoundTrips(): void
    {
        $payload = ['columns' => ['id', 'blob', 'n'], 'rows' => [[1, "\x00\xff\xfe binary", null], [2, 'ż', 1.5]]];

        $this->driver->set('k', $payload, 60);

        self::assertSame($payload, $this->driver->get('k'));
    }

    /**
     * Asserts an unknown key misses.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testUnknownKeyMisses(): void
    {
        self::assertNull($this->driver->get('missing'));
    }

    /**
     * Asserts set() overwrites an existing entry.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testSetOverwrites(): void
    {
        $this->driver->set('k', ['v' => 1], 60);
        $this->driver->set('k', ['v' => 2], 60);

        self::assertSame(['v' => 2], $this->driver->get('k'));
    }

    /**
     * Asserts an entry expires exactly at its TTL.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testEntryExpiresAtTtl(): void
    {
        $this->driver->set('k', ['v' => 1], 60);

        $this->clock->advance(59);
        self::assertSame(['v' => 1], $this->driver->get('k'));

        $this->clock->advance(1);
        self::assertNull($this->driver->get('k'));
    }

    /**
     * Asserts tables never written report version 0, in the requested order.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testUnwrittenTablesAreAtVersionZero(): void
    {
        self::assertSame(['users' => 0, 'posts' => 0], $this->driver->versions('users', 'posts'));
        self::assertSame([], $this->driver->versions());
    }

    /**
     * Asserts bump() increments each given table once, ignoring duplicates.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testBumpIncrementsEachTableOnce(): void
    {
        $this->driver->bump('users', 'posts', 'users');
        $this->driver->bump('users');

        self::assertSame(['users' => 2, 'posts' => 1, 'tags' => 0], $this->driver->versions('users', 'posts', 'tags'));
    }

    /**
     * Asserts flush() removes entries but keeps versions.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testFlushRemovesEntriesAndKeepsVersions(): void
    {
        $this->driver->bump('users');
        $this->driver->set('k', ['v' => 1], 60);

        $this->driver->flush();

        self::assertNull($this->driver->get('k'));
        self::assertSame(['users' => 1], $this->driver->versions('users'));
    }

    /**
     * Asserts prune() removes only expired entries and reports how many.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testPruneRemovesOnlyExpiredEntries(): void
    {
        $this->driver->set('short', ['v' => 1], 10);
        $this->driver->set('long', ['v' => 2], 100);

        $this->clock->advance(10);

        self::assertSame(1, $this->driver->prune());
        self::assertSame(['v' => 2], $this->driver->get('long'));
        self::assertSame(0, $this->driver->prune());
    }
}
