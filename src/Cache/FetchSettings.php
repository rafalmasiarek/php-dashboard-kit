<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache;

use PDO;

/**
 * Connection-level fetch attributes shared by CachingPdo with its statements.
 *
 * A statement served from cache shapes rows itself, so it needs the connection's
 * default fetch mode and column-name case, which PDOStatement cannot read from
 * its PDO. CachingPdo keeps this bag in sync on every setAttribute() call.
 *
 * @internal
 *
 * @package rafalmasiarek\DashboardKit\Cache
 *
 * @since 6.1.1
 */
final class FetchSettings
{
    /**
     * Fetch mode used when a fetch call passes PDO::FETCH_DEFAULT.
     *
     * @var int
     */
    public int $defaultFetchMode = PDO::FETCH_BOTH;

    /**
     * Column-name case applied to associative keys (PDO::CASE_*).
     *
     * @var int
     */
    public int $columnCase = PDO::CASE_NATURAL;

    /**
     * Records an attribute change when it is one this bag tracks.
     *
     * @since 6.1.1
     *
     * @param int   $attribute PDO::ATTR_* constant.
     * @param mixed $value     New attribute value.
     *
     * @return void
     */
    public function apply(int $attribute, mixed $value): void
    {
        if ($attribute === PDO::ATTR_DEFAULT_FETCH_MODE) {
            $this->defaultFetchMode = (int) $value;
        } elseif ($attribute === PDO::ATTR_CASE) {
            $this->columnCase = (int) $value;
        }
    }
}
