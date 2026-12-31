<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache\Driver;

use Closure;
use PDO;
use PDOException;
use Psr\Clock\ClockInterface;
use rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface;
use rafalmasiarek\DashboardKit\Utils\SystemClock;

/**
 * Database-backed cache driver storing entries in `_cache_entries` and table
 * versions in `_cache_versions`.
 *
 * Must be given a connection of its own — never the application's CachingPdo
 * nor any connection the application issues statements on — because its
 * queries would otherwise change that connection's state (lastInsertId(),
 * errorInfo()) between the application's statements. The connection may be
 * passed lazily as a factory, so it is opened only on first cache use.
 *
 * Tables are created on demand: the first statement that fails because a table
 * is missing creates both tables and is retried once, so a running system issues
 * no DDL. Timestamps are Unix seconds from the injected clock, so expiry never
 * depends on the database session's time zone. Payloads are PHP-serialized
 * (binary-safe) and unserialized with allowed_classes disabled.
 *
 * MySQL/MariaDB and SQLite are supported.
 *
 * @api
 *
 * @package rafalmasiarek\DashboardKit\Cache\Driver
 */
final class PdoQueryCacheDriver implements QueryCacheDriverInterface
{
    /**
     * Table holding cached result sets.
     *
     * @var string
     */
    private const ENTRIES = '_cache_entries';

    /**
     * Table holding per-table version counters.
     *
     * @var string
     */
    private const VERSIONS = '_cache_versions';

    /**
     * Opened connection, or null until first use.
     *
     * @var PDO|null
     */
    private ?PDO $pdo = null;

    /**
     * Clock providing Unix timestamps.
     *
     * @var ClockInterface
     */
    private ClockInterface $clock;

    /**
     * @param PDO|Closure(): PDO  $connection Dedicated connection, or a factory opening it on first use.
     * @param ClockInterface|null $clock      Clock for cached_at/expires_at. Defaults to SystemClock.
     */
    public function __construct(
        private readonly PDO|Closure $connection,
        ?ClockInterface $clock = null,
    ) {
        $this->clock = $clock ?? new SystemClock();
    }

    /**
     * Retrieves a non-expired entry.
     *
     * @param string $key Cache key.
     *
     * @return array<mixed>|null
     *
     * @throws PDOException When the database cannot be queried.
     */
    public function get(string $key): ?array
    {
        $now     = $this->now();
        $payload = $this->run(static function (PDO $pdo) use ($key, $now): mixed {
            $stmt = $pdo->prepare('SELECT payload FROM `' . self::ENTRIES . '` WHERE cache_key = ? AND expires_at > ?');
            $stmt->execute([$key, $now]);

            return $stmt->fetchColumn();
        });

        if (!is_string($payload)) {
            return null;
        }

        $decoded = unserialize($payload, ['allowed_classes' => false]);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Stores an entry, replacing any existing one.
     *
     * @param string       $key     Cache key.
     * @param array<mixed> $payload Result set.
     * @param int          $ttl     Time-to-live in seconds.
     *
     * @return void
     *
     * @throws PDOException When the database cannot be written.
     */
    public function set(string $key, array $payload, int $ttl): void
    {
        $now = $this->now();

        $this->run(static function (PDO $pdo) use ($key, $payload, $ttl, $now): void {
            $stmt = $pdo->prepare(
                'REPLACE INTO `' . self::ENTRIES . '` (cache_key, payload, cached_at, expires_at) VALUES (?, ?, ?, ?)'
            );
            $stmt->bindValue(1, $key);
            $stmt->bindValue(2, serialize($payload), PDO::PARAM_LOB);
            $stmt->bindValue(3, $now, PDO::PARAM_INT);
            $stmt->bindValue(4, $now + $ttl, PDO::PARAM_INT);
            $stmt->execute();
        });
    }

    /**
     * Returns the version of each table.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return array<string, int>
     *
     * @throws PDOException When the database cannot be queried.
     */
    public function versions(string ...$tables): array
    {
        if ($tables === []) {
            return [];
        }

        $stored = $this->run(static function (PDO $pdo) use ($tables): array {
            $placeholders = implode(', ', array_fill(0, count($tables), '?'));
            $stmt = $pdo->prepare(
                'SELECT table_name, version FROM `' . self::VERSIONS . "` WHERE table_name IN ({$placeholders})"
            );
            $stmt->execute(array_values($tables));

            return $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
        });

        $versions = [];
        foreach ($tables as $table) {
            $versions[$table] = (int) ($stored[$table] ?? 0);
        }

        return $versions;
    }

    /**
     * Atomically increments the version of each table in a single statement.
     *
     * @since 6.1.1
     *
     * @param string ...$tables Table names.
     *
     * @return void
     *
     * @throws PDOException When the database cannot be written.
     */
    public function bump(string ...$tables): void
    {
        $tables = array_values(array_unique($tables));
        if ($tables === []) {
            return;
        }

        $now = $this->now();

        $this->run(function (PDO $pdo) use ($tables, $now): void {
            $rows   = implode(', ', array_fill(0, count($tables), '(?, 1, ?)'));
            $upsert = $this->isMysql($pdo)
                ? 'ON DUPLICATE KEY UPDATE version = version + 1, updated_at = VALUES(updated_at)'
                : 'ON CONFLICT(table_name) DO UPDATE SET version = version + 1, updated_at = excluded.updated_at';

            $params = [];
            foreach ($tables as $table) {
                $params[] = $table;
                $params[] = $now;
            }

            $pdo->prepare(
                'INSERT INTO `' . self::VERSIONS . "` (table_name, version, updated_at) VALUES {$rows} {$upsert}"
            )->execute($params);
        });
    }

    /**
     * Removes every entry; versions are kept.
     *
     * @return void
     *
     * @throws PDOException When the database cannot be written.
     */
    public function flush(): void
    {
        $this->run(static fn(PDO $pdo): int|false => $pdo->exec('DELETE FROM `' . self::ENTRIES . '`'));
    }

    /**
     * Removes expired entries.
     *
     * @since 6.1.1
     *
     * @return int Number of entries removed.
     *
     * @throws PDOException When the database cannot be written.
     */
    public function prune(): int
    {
        $now = $this->now();

        return $this->run(static function (PDO $pdo) use ($now): int {
            $stmt = $pdo->prepare('DELETE FROM `' . self::ENTRIES . '` WHERE expires_at <= ?');
            $stmt->execute([$now]);

            return $stmt->rowCount();
        });
    }

    /**
     * Runs an operation, creating the tables and retrying once when one is missing.
     *
     * @template T
     *
     * @param Closure(PDO): T $operation Operation to run.
     *
     * @return T
     *
     * @throws PDOException When the operation fails for another reason, or fails again after creating the tables.
     */
    private function run(Closure $operation): mixed
    {
        $pdo = $this->connection();

        try {
            return $operation($pdo);
        } catch (PDOException $e) {
            if (!$this->isMissingTable($e)) {
                throw $e;
            }
        }

        $this->createTables($pdo);

        return $operation($pdo);
    }

    /**
     * Returns the dedicated connection, opening it on first use.
     *
     * @return PDO
     */
    private function connection(): PDO
    {
        if ($this->pdo === null) {
            $pdo = $this->connection instanceof Closure ? ($this->connection)() : $this->connection;
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $this->pdo = $pdo;
        }

        return $this->pdo;
    }

    /**
     * Returns true when the exception reports a missing table.
     *
     * @param PDOException $e Exception thrown by an operation.
     *
     * @return bool
     */
    private function isMissingTable(PDOException $e): bool
    {
        return $e->getCode() === '42S02' || str_contains($e->getMessage(), 'no such table');
    }

    /**
     * Returns true for a MySQL or MariaDB connection.
     *
     * @param PDO $pdo Connection.
     *
     * @return bool
     */
    private function isMysql(PDO $pdo): bool
    {
        return $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
    }

    /**
     * Creates both cache tables when absent.
     *
     * @param PDO $pdo Connection.
     *
     * @return void
     */
    private function createTables(PDO $pdo): void
    {
        if ($this->isMysql($pdo)) {
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `' . self::ENTRIES . '` (
                    `cache_key`  CHAR(32)        NOT NULL,
                    `payload`    LONGBLOB        NOT NULL,
                    `cached_at`  BIGINT UNSIGNED NOT NULL,
                    `expires_at` BIGINT UNSIGNED NOT NULL,
                    PRIMARY KEY (`cache_key`),
                    INDEX `idx_cache_entries_expires_at` (`expires_at`)
                ) ENGINE=InnoDB'
            );
            $pdo->exec(
                'CREATE TABLE IF NOT EXISTS `' . self::VERSIONS . '` (
                    `table_name` VARCHAR(191)    NOT NULL,
                    `version`    BIGINT UNSIGNED NOT NULL,
                    `updated_at` BIGINT UNSIGNED NOT NULL,
                    PRIMARY KEY (`table_name`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
            );

            return;
        }

        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `' . self::ENTRIES . '` (
                `cache_key`  TEXT    NOT NULL PRIMARY KEY,
                `payload`    BLOB    NOT NULL,
                `cached_at`  INTEGER NOT NULL,
                `expires_at` INTEGER NOT NULL
            )'
        );
        $pdo->exec('CREATE INDEX IF NOT EXISTS `idx_cache_entries_expires_at` ON `' . self::ENTRIES . '` (`expires_at`)');
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS `' . self::VERSIONS . '` (
                `table_name` TEXT    NOT NULL PRIMARY KEY,
                `version`    INTEGER NOT NULL,
                `updated_at` INTEGER NOT NULL
            )'
        );
    }

    /**
     * Returns the current Unix time from the clock.
     *
     * @return int
     */
    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
