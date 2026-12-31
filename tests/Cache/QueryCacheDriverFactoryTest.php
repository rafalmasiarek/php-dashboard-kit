<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache;

use DI\Container;
use InvalidArgumentException;
use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use rafalmasiarek\DashboardKit\Cache\CachingPdo;
use rafalmasiarek\DashboardKit\Cache\Driver\ArrayQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\Driver\NullQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\Driver\PdoQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverFactory;
use rafalmasiarek\DashboardKit\Tests\Cache\Fixtures\FrozenClock;

/**
 * Asserts `query_cache.driver` selection and the null-driver fast path of CachingPdo.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache
 *
 * @since 6.1.1
 */
#[CoversClass(QueryCacheDriverFactory::class)]
#[CoversClass(CachingPdo::class)]
final class QueryCacheDriverFactoryTest extends TestCase
{
    /**
     * Builds a driver from a config value with a connection factory that must stay unused.
     *
     * @param mixed $driver Config value.
     * @param int   $opened Incremented whenever the connection factory runs.
     *
     * @return object Built driver.
     */
    private function build(mixed $driver, int &$opened = 0): object
    {
        return (new QueryCacheDriverFactory($driver))->create(
            new Container(),
            static function () use (&$opened): PDO {
                $opened++;
                return new PDO('sqlite::memory:');
            },
            new FrozenClock(),
        );
    }

    /**
     * Asserts caching is disabled by default.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testDefaultsToNullDriver(): void
    {
        self::assertTrue((new QueryCacheDriverFactory(null))->isNull());
        self::assertInstanceOf(NullQueryCacheDriver::class, $this->build(null));
    }

    /**
     * Asserts 'pdo' builds the database driver without opening its connection.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testPdoDriverOpensItsConnectionLazily(): void
    {
        $opened = 0;
        $driver = $this->build('pdo', $opened);

        self::assertInstanceOf(PdoQueryCacheDriver::class, $driver);
        self::assertSame(0, $opened);

        $driver->versions('users');

        self::assertSame(1, $opened);
    }

    /**
     * Asserts a driver class name is resolved from the container.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testClassNameIsResolvedFromContainer(): void
    {
        self::assertInstanceOf(ArrayQueryCacheDriver::class, $this->build(ArrayQueryCacheDriver::class));
    }

    /**
     * Asserts a Closure receives the container and its driver is used.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testClosureBuildsDriver(): void
    {
        $driver = new ArrayQueryCacheDriver();

        self::assertSame($driver, $this->build(static fn(ContainerInterface $c) => $driver));
    }

    /**
     * Provides config values that must be rejected up front.
     *
     * @since 6.1.1
     *
     * @return array<string, array{mixed}>
     */
    public static function invalidDriverProvider(): array
    {
        return [
            'unknown name'       => ['redis'],
            'non-driver class'   => [\stdClass::class],
            'non-string scalar'  => [1],
        ];
    }

    /**
     * Asserts an invalid config value fails when the factory is created.
     *
     * @since 6.1.1
     *
     * @param mixed $driver Invalid config value.
     *
     * @return void
     */
    #[DataProvider('invalidDriverProvider')]
    public function testInvalidDriverIsRejected(mixed $driver): void
    {
        $this->expectException(InvalidArgumentException::class);

        new QueryCacheDriverFactory($driver);
    }

    /**
     * Asserts a Closure that does not return a driver is rejected.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testClosureReturningNonDriverIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->build(static fn() => new \stdClass());
    }

    /**
     * Asserts CachingPdo with the null driver hands out plain statements.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testNullDriverConnectionBehavesAsPlainPdo(): void
    {
        $pdo = new CachingPdo('sqlite::memory:', '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], new NullQueryCacheDriver(), 300, 'app_');
        $pdo->exec('CREATE TABLE app_users (id INTEGER PRIMARY KEY, name TEXT)');
        $pdo->exec("INSERT INTO app_users (name) VALUES ('ann')");

        $stmt = $pdo->prepare('SELECT name FROM ' . $pdo->table('users'));

        self::assertFalse($pdo->isCachingEnabled());
        self::assertSame(\PDOStatement::class, $stmt::class);
        self::assertSame(['ann'], $pdo->query('SELECT name FROM app_users', PDO::FETCH_COLUMN, 0)->fetchAll());
        self::assertSame('1', $pdo->lastInsertId());
    }

    /**
     * Asserts CachingPdo with a storing driver reports caching as enabled.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testStoringDriverEnablesCaching(): void
    {
        $pdo = new CachingPdo('sqlite::memory:', '', '', [], new ArrayQueryCacheDriver());

        self::assertTrue($pdo->isCachingEnabled());
    }
}
