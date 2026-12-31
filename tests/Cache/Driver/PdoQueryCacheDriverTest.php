<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache\Driver;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use rafalmasiarek\DashboardKit\Cache\Driver\PdoQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface;
use rafalmasiarek\DashboardKit\Tests\Cache\Fixtures\FrozenClock;

/**
 * Runs the driver contract against PdoQueryCacheDriver on SQLite, plus its
 * connection and schema handling.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache\Driver
 *
 * @since 6.1.1
 */
#[CoversClass(PdoQueryCacheDriver::class)]
final class PdoQueryCacheDriverTest extends QueryCacheDriverContractTestCase
{
    /**
     * Path of the temporary SQLite database file.
     *
     * @var string
     */
    private string $dbFile;

    /**
     * Creates the database-backed driver over a fresh SQLite file.
     *
     * @since 6.1.1
     *
     * @param FrozenClock $clock Clock the driver must use.
     *
     * @return QueryCacheDriverInterface
     */
    protected function createDriver(FrozenClock $clock): QueryCacheDriverInterface
    {
        $this->dbFile = tempnam(sys_get_temp_dir(), 'dk-driver-');

        return new PdoQueryCacheDriver(new PDO('sqlite:' . $this->dbFile), $clock);
    }

    /**
     * Removes the temporary database file.
     *
     * @since 6.1.1
     *
     * @return void
     */
    protected function tearDown(): void
    {
        @unlink($this->dbFile);
    }

    /**
     * Asserts a connection factory is not called until the cache is first used.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testConnectionFactoryIsCalledOnFirstUseOnly(): void
    {
        $opened = 0;
        $driver = new PdoQueryCacheDriver(function () use (&$opened): PDO {
            $opened++;
            return new PDO('sqlite:' . $this->dbFile);
        });

        self::assertSame(0, $opened);

        $driver->versions('users');
        $driver->get('k');

        self::assertSame(1, $opened);
    }

    /**
     * Asserts tables are created on demand and never touched before first use.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testTablesAreCreatedOnDemand(): void
    {
        $inspect = new PDO('sqlite:' . $this->dbFile);
        $tables  = static fn(): array => $inspect->query("SELECT name FROM sqlite_master WHERE type = 'table' ORDER BY name")->fetchAll(PDO::FETCH_COLUMN);

        self::assertSame([], $tables());

        $this->driver->get('k');

        self::assertSame(['_cache_entries', '_cache_versions'], $tables());
    }

    /**
     * Asserts versions and entries are shared between driver instances on one database.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testStateIsSharedAcrossInstances(): void
    {
        $other = new PdoQueryCacheDriver(new PDO('sqlite:' . $this->dbFile), $this->clock);

        $this->driver->bump('users');
        $this->driver->set('k', ['v' => 1], 60);

        self::assertSame(['users' => 1], $other->versions('users'));
        self::assertSame(['v' => 1], $other->get('k'));
    }

    /**
     * Asserts a stored payload containing an object is not revived as that object.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testPayloadObjectsAreNotUnserialized(): void
    {
        $this->driver->set('k', ['obj' => new \ArrayObject([1])], 60);

        self::assertInstanceOf(\__PHP_Incomplete_Class::class, $this->driver->get('k')['obj']);
    }
}
