<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache\Driver;

use PHPUnit\Framework\Attributes\CoversClass;
use rafalmasiarek\DashboardKit\Cache\Driver\ArrayQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface;
use rafalmasiarek\DashboardKit\Tests\Cache\Fixtures\FrozenClock;

/**
 * Runs the driver contract against ArrayQueryCacheDriver.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache\Driver
 *
 * @since 6.1.1
 */
#[CoversClass(ArrayQueryCacheDriver::class)]
final class ArrayQueryCacheDriverTest extends QueryCacheDriverContractTestCase
{
    /**
     * Creates the in-memory driver.
     *
     * @since 6.1.1
     *
     * @param FrozenClock $clock Clock the driver must use.
     *
     * @return QueryCacheDriverInterface
     */
    protected function createDriver(FrozenClock $clock): QueryCacheDriverInterface
    {
        return new ArrayQueryCacheDriver($clock);
    }
}
