<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache\Fixtures;

/**
 * Row class used to exercise PDO::FETCH_CLASS through the cache layer.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache\Fixtures
 *
 * @since 6.1.1
 */
final class UserRow
{
    /**
     * User id, populated by PDO.
     *
     * @var int|string|null
     */
    public int|string|null $id = null;

    /**
     * User name, populated by PDO.
     *
     * @var string|null
     */
    public ?string $name = null;

    /**
     * Joined post id, populated by PDO.
     *
     * @var int|string|null
     */
    public int|string|null $post_id = null;
}
