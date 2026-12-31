<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache;

use PDO;
use PDOStatement;
use rafalmasiarek\DashboardKit\Cache\Driver\NullQueryCacheDriver;

/**
 * PDO subclass that caches SELECT query results with version-based invalidation.
 *
 * Drop-in replacement for PDO: type-compatible (extends PDO), registered
 * as PDO::class in the DI container. All prepared statements automatically
 * become CachingStatement instances via PDO::ATTR_STATEMENT_CLASS.
 *
 * exec() and query() are overridden so statements that bypass prepare/execute
 * still bump the versions of the tables they write.
 *
 * The driver must never execute statements on this connection (see
 * QueryCacheDriverInterface): a database-backed driver needs a dedicated one.
 *
 * @package rafalmasiarek\DashboardKit\Cache
 */
class CachingPdo extends PDO
{
    /**
     * Shared SQL table name parser reused across all exec() calls.
     *
     * @var SqlTableExtractor
     */
    private SqlTableExtractor $extractor;

    /**
     * Shared transaction state bag coordinating this connection and all its prepared statements.
     *
     * @var TransactionState
     */
    private TransactionState $txState;

    /**
     * Fetch attributes shared with statements so cached results are shaped like live ones.
     *
     * @var FetchSettings
     */
    private FetchSettings $fetchSettings;

    /**
     * False when the attached driver is NullQueryCacheDriver.
     *
     * @var bool
     */
    private bool $cachingEnabled;

    /**
     * @param string                    $dsn        PDO DSN string.
     * @param string                    $username   Database user.
     * @param string                    $password   Database password.
     * @param array<int, mixed>         $options    PDO driver options.
     * @param QueryCacheDriverInterface $driver     Cache driver; must not use this connection.
     * @param int                       $defaultTtl Default cache TTL in seconds. Default: 300.
     * @param string                    $tablePrefix Optional prefix prepended by table(). Default: ''.
     */
    public function __construct(
        string $dsn,
        string $username,
        #[\SensitiveParameter] string $password,
        array  $options,
        private readonly QueryCacheDriverInterface $driver,
        private readonly int                       $defaultTtl  = 300,
        private readonly string                    $tablePrefix = '',
    ) {
        parent::__construct($dsn, $username, $password, $options);

        $this->extractor     = new SqlTableExtractor();
        $this->txState       = new TransactionState();
        $this->fetchSettings = new FetchSettings();

        foreach ($options as $attribute => $value) {
            $this->fetchSettings->apply((int) $attribute, $value);
        }

        // With caching disabled, statements stay plain PDOStatements: no SQL parsing, no result buffering.
        $this->cachingEnabled = !$driver instanceof NullQueryCacheDriver;

        if ($this->cachingEnabled) {
            $this->setAttribute(PDO::ATTR_STATEMENT_CLASS, [
                CachingStatement::class,
                [$this->driver, $this->defaultTtl, $this->extractor, $this->txState, $this->fetchSettings],
            ]);
        }
    }

    /**
     * Returns true when a storing cache driver is attached.
     *
     * @since 6.1.1
     *
     * @return bool False for NullQueryCacheDriver, where this connection behaves as plain PDO.
     */
    public function isCachingEnabled(): bool
    {
        return $this->cachingEnabled;
    }

    /**
     * Sets a connection attribute, keeping fetch settings shared with statements in sync.
     *
     * @since 6.1.1
     *
     * @param int   $attribute PDO::ATTR_* constant.
     * @param mixed $value     Attribute value.
     *
     * @return bool
     */
    public function setAttribute(int $attribute, mixed $value): bool
    {
        $result = parent::setAttribute($attribute, $value);
        if ($result) {
            $this->fetchSettings->apply($attribute, $value);
        }

        return $result;
    }

    /**
     * Prepares and executes a statement through the cache layer.
     *
     * Native PDO::query() executes internally, bypassing CachingStatement::execute(),
     * so it neither used the cache nor invalidated it on writes.
     *
     * @since 6.1.1
     *
     * @param string $query            SQL to run.
     * @param int|null $fetchMode      Optional PDO::FETCH_* mode for the returned statement.
     * @param mixed  ...$fetchModeArgs Fetch mode arguments.
     *
     * @return PDOStatement|false Executed statement, or false on failure in silent error mode.
     *
     * @throws \PDOException When preparing or executing fails and the connection uses ERRMODE_EXCEPTION.
     */
    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        if (!$this->cachingEnabled) {
            return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
        }

        $stmt = $this->prepare($query);
        if ($stmt === false) {
            return false;
        }

        if ($fetchMode !== null) {
            $stmt->setFetchMode($fetchMode, ...$fetchModeArgs);
        }

        return $stmt->execute() ? $stmt : false;
    }

    /**
     * Returns the prefixed table name for use in raw SQL queries.
     *
     * Use this in every handler that builds SQL manually so that the configured
     * table prefix is applied consistently:
     *   $db->prepare("SELECT * FROM `" . $db->table('short_links') . "` WHERE ...")
     *
     * When no prefix is configured, the name is returned as-is.
     *
     * @param  string $name Logical (un-prefixed) table name.
     * @return string Prefixed table name ready for use in SQL.
     */
    public function table(string $name): string
    {
        return $this->tablePrefix . $name;
    }

    /**
     * Executes a raw SQL statement and bumps the versions of the tables it writes.
     *
     * DDL statements that change existing tables (ALTER, DROP, TRUNCATE, RENAME)
     * bump them like data writes; CREATE never does.
     *
     * When a transaction is active, dirty table names are accumulated in
     * TransactionState rather than bumped immediately; CachingPdo::commit()
     * bumps them once the transaction is durably written.
     *
     * @param  string    $statement SQL to execute.
     * @return int|false Number of affected rows, or false on failure.
     */
    public function exec(string $statement): int|false
    {
        $result = parent::exec($statement);

        if ($result !== false && $this->cachingEnabled) {
            $info = $this->extractor->extract($statement);
            if ($info['is_write'] && $info['tables'] !== []) {
                if ($this->txState->active) {
                    array_push($this->txState->dirtyTables, ...$info['tables']);
                } else {
                    CachingStatement::bumpSafely($this->driver, $info['tables']);
                }
            }
        }

        return $result;
    }

    /**
     * Starts a PDO transaction and enables transaction-mode on the shared state.
     *
     * While the transaction is active, CachingStatement will bypass the query cache
     * on reads and accumulate write table names in TransactionState::$dirtyTables
     * rather than invalidating immediately.
     *
     * @return bool
     */
    public function beginTransaction(): bool
    {
        $result = parent::beginTransaction();
        if ($result) {
            $this->txState->active      = true;
            $this->txState->dirtyTables = [];
        }
        return $result;
    }

    /**
     * Commits the active transaction and bumps the versions of all tables written during it.
     *
     * The bump is deferred until commit: a reader that reads versions before the
     * commit stores its result under versions the bump then supersedes.
     *
     * @return bool
     */
    public function commit(): bool
    {
        $result = parent::commit();
        $dirty  = array_unique($this->txState->dirtyTables);
        $this->txState->active      = false;
        $this->txState->dirtyTables = [];
        if ($result && $dirty !== []) {
            CachingStatement::bumpSafely($this->driver, array_values($dirty));
        }
        return $result;
    }

    /**
     * Rolls back the active transaction and discards accumulated dirty-table tracking.
     *
     * No invalidation is issued — rolled-back writes never reached the DB, so
     * cached SELECT results remain valid and no cache purge is needed.
     *
     * @return bool
     */
    public function rollBack(): bool
    {
        $result = parent::rollBack();
        $this->txState->active      = false;
        $this->txState->dirtyTables = [];
        return $result;
    }
}
