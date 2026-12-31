<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache\Fixtures;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Clock that stays at a fixed instant until advanced explicitly.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache\Fixtures
 *
 * @since 6.1.1
 */
final class FrozenClock implements ClockInterface
{
    /**
     * Current instant.
     *
     * @var DateTimeImmutable
     */
    private DateTimeImmutable $now;

    /**
     * Creates the clock at the given Unix time.
     *
     * @since 6.1.1
     *
     * @param int $timestamp Initial Unix time.
     */
    public function __construct(int $timestamp = 1_800_000_000)
    {
        $this->now = (new DateTimeImmutable())->setTimestamp($timestamp);
    }

    /**
     * Returns the current instant.
     *
     * @since 6.1.1
     *
     * @return DateTimeImmutable
     */
    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    /**
     * Moves the clock forward.
     *
     * @since 6.1.1
     *
     * @param int $seconds Seconds to advance.
     *
     * @return void
     */
    public function advance(int $seconds): void
    {
        $this->now = $this->now->modify("+{$seconds} seconds");
    }
}
