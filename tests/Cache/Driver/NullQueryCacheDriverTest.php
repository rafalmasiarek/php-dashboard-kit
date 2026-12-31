<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache\Driver;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use rafalmasiarek\DashboardKit\Cache\Driver\NullQueryCacheDriver;

/**
 * Asserts NullQueryCacheDriver stores nothing.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache\Driver
 *
 * @since 6.1.1
 */
#[CoversClass(NullQueryCacheDriver::class)]
final class NullQueryCacheDriverTest extends TestCase
{
    /**
     * Asserts every lookup misses and every table stays at version 0.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testStoresNothing(): void
    {
        $driver = new NullQueryCacheDriver();

        $driver->set('k', ['v' => 1], 60);
        $driver->bump('users');

        self::assertNull($driver->get('k'));
        self::assertSame(['users' => 0], $driver->versions('users'));
        self::assertSame(0, $driver->prune());
    }
}
