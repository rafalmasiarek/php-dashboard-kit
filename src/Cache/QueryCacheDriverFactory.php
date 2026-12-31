<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache;

use Closure;
use InvalidArgumentException;
use PDO;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use rafalmasiarek\DashboardKit\Cache\Driver\NullQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\Driver\PdoQueryCacheDriver;

/**
 * Builds the query cache driver selected by the `query_cache.driver` config key.
 *
 * Accepted values:
 *   'null'       — caching disabled (default);
 *   'pdo'        — PdoQueryCacheDriver on a dedicated, lazily opened connection;
 *   class-string — a QueryCacheDriverInterface implementation resolved from the container;
 *   Closure      — fn(ContainerInterface): QueryCacheDriverInterface.
 *
 * @internal
 *
 * @package rafalmasiarek\DashboardKit\Cache
 *
 * @since 6.1.1
 */
final class QueryCacheDriverFactory
{
    /**
     * Driver selection as given in config.
     *
     * @var string|Closure(ContainerInterface): QueryCacheDriverInterface
     */
    private string|Closure $driver;

    /**
     * Validates the configured driver selection.
     *
     * @since 6.1.1
     *
     * @param mixed $driver Value of `query_cache.driver`; null means the default.
     *
     * @throws InvalidArgumentException When the value is not 'null', 'pdo', an existing class or a Closure.
     */
    public function __construct(mixed $driver)
    {
        $driver ??= 'null';

        if ($driver instanceof Closure || $driver === 'null' || $driver === 'pdo') {
            $this->driver = $driver;
            return;
        }

        if (!is_string($driver) || !class_exists($driver) || !is_subclass_of($driver, QueryCacheDriverInterface::class)) {
            throw new InvalidArgumentException(sprintf(
                "query_cache.driver must be 'null', 'pdo', a %s class name or a Closure; got %s.",
                QueryCacheDriverInterface::class,
                is_string($driver) ? "'{$driver}'" : get_debug_type($driver),
            ));
        }

        $this->driver = $driver;
    }

    /**
     * Returns true when the selection disables caching.
     *
     * @since 6.1.1
     *
     * @return bool
     */
    public function isNull(): bool
    {
        return $this->driver === 'null';
    }

    /**
     * Builds the selected driver.
     *
     * @since 6.1.1
     *
     * @param ContainerInterface    $container  Container used to resolve class-string and Closure drivers.
     * @param Closure(): PDO        $connection Factory opening a new connection dedicated to the cache.
     * @param ClockInterface        $clock      Clock for the database-backed driver.
     *
     * @return QueryCacheDriverInterface
     *
     * @throws InvalidArgumentException When a class-string or Closure does not yield a QueryCacheDriverInterface.
     */
    public function create(ContainerInterface $container, Closure $connection, ClockInterface $clock): QueryCacheDriverInterface
    {
        $driver = match (true) {
            $this->driver === 'null'        => new NullQueryCacheDriver(),
            $this->driver === 'pdo'         => new PdoQueryCacheDriver($connection, $clock),
            $this->driver instanceof Closure => ($this->driver)($container),
            default                         => $container->get($this->driver),
        };

        if (!$driver instanceof QueryCacheDriverInterface) {
            throw new InvalidArgumentException(sprintf(
                'query_cache.driver produced %s, expected %s.',
                get_debug_type($driver),
                QueryCacheDriverInterface::class,
            ));
        }

        return $driver;
    }
}
