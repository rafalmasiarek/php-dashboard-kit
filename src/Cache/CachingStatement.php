<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache;

use Iterator;
use PDO;
use PDOException;
use PDOStatement;

/**
 * PDOStatement subclass that transparently caches SELECT results using version-based invalidation.
 *
 * Instantiated automatically by CachingPdo via PDO::ATTR_STATEMENT_CLASS.
 * Never constructed directly.
 *
 * Behaviour per statement type:
 *   SELECT  — checks the driver before executing; on a miss, executes, captures
 *             the full result set in a canonical form (column names + numeric
 *             rows) and caches it keyed by sql + params + read tables' versions.
 *   WRITE   — INSERT/UPDATE/DELETE/REPLACE and DDL; executes normally, then
 *             bumps the versions of the affected tables.
 *   UNCACHEABLE — reads that are not a plain SELECT over application data (no
 *             tables, volatile functions, locking reads, catalog tables) pass
 *             through to PDO unchanged.
 *   SYSTEM  — queries touching cache or schema-state system tables are always passed
 *             through to PDO unchanged (no caching, no invalidation).
 *   TRANSACTION-ACTIVE — bypasses cache entirely; write table names are appended to
 *             TransactionState::$dirtyTables for deferred invalidation on commit.
 *
 * A cached SELECT behaves like an executed one for every fetch API: fetch(),
 * fetchAll(), fetchColumn(), fetchObject(), iteration, rowCount() and
 * columnCount(), in the ASSOC, NUM, BOTH, OBJ, COLUMN and KEY_PAIR modes (and
 * FETCH_DEFAULT resolving to one of them). Anything else — other modes, scrollable
 * cursors, getColumnMeta() — transparently runs the real query and continues from
 * the same row, so a cache hit is never observable as different behaviour.
 *
 * @package rafalmasiarek\DashboardKit\Cache
 */
final class CachingStatement extends PDOStatement
{
    /**
     * Tables whose queries always bypass the cache to avoid circular dependency.
     *
     * @var list<string>
     */
    private const SYSTEM_TABLES = ['_cache_entries', '_cache_versions', '_query_cache', '_table_version', '_schema_state'];

    /**
     * Fetch modes a cached result can reproduce row by row.
     *
     * @var list<int>
     */
    private const ROW_MODES = [PDO::FETCH_ASSOC, PDO::FETCH_NUM, PDO::FETCH_BOTH, PDO::FETCH_OBJ];

    /**
     * Values captured by bindValue() calls, used to build the cache key when
     * execute() is called without an explicit $params array.
     *
     * @var array<string|int, mixed>
     */
    private array $boundValues = [];

    /**
     * Variables bound by reference with bindParam(), read at execute() time.
     *
     * @var array<string|int, mixed>
     */
    private array $boundParams = [];

    /**
     * Fetch mode and arguments set with setFetchMode(), or null when unset.
     *
     * @var array{int, list<mixed>}|null
     */
    private ?array $statementFetchMode = null;

    /**
     * Column names of the result set being served from cache, or null when the
     * statement is a live PDO result.
     *
     * @var list<string>|null
     */
    private ?array $hitColumns = null;

    /**
     * Rows (numeric, in column order) of the result set being served from cache.
     *
     * @var list<list<mixed>>
     */
    private array $hitRows = [];

    /**
     * Index of the next cached row to return.
     *
     * @var int
     */
    private int $cursor = 0;

    /**
     * Parameters of the execute() call being served from cache, replayed when
     * the real query must run.
     *
     * @var array<mixed>|null
     */
    private ?array $hitParams = null;

    /**
     * @param QueryCacheDriverInterface $driver        Cache driver.
     * @param int                       $defaultTtl    Cache entry TTL in seconds.
     * @param SqlTableExtractor         $extractor     SQL table-name parser.
     * @param TransactionState          $txState       Shared transaction coordination bag from CachingPdo.
     * @param FetchSettings             $fetchSettings Connection fetch attributes from CachingPdo.
     */
    protected function __construct(
        private readonly QueryCacheDriverInterface $driver,
        private readonly int                       $defaultTtl,
        private readonly SqlTableExtractor         $extractor,
        private readonly TransactionState          $txState,
        private readonly FetchSettings             $fetchSettings,
    ) {}

    /**
     * Intercepts parameter binding to track values for cache-key construction.
     *
     * @param string|int $param Column name or positional index.
     * @param mixed      $value Value to bind.
     * @param int        $type  PDO::PARAM_* constant.
     * @return bool
     */
    public function bindValue(string|int $param, mixed $value, int $type = PDO::PARAM_STR): bool
    {
        unset($this->boundParams[$param]);
        $this->boundValues[$param] = $value;
        return parent::bindValue($param, $value, $type);
    }

    /**
     * Intercepts by-reference binding so the variable's value at execute() time is part of the cache key.
     *
     * @since 6.1.1
     *
     * @param string|int $param         Parameter name or positional index.
     * @param mixed      $var           Variable bound by reference.
     * @param int        $type          PDO::PARAM_* constant.
     * @param int        $maxLength     Maximum length for output parameters.
     * @param mixed      $driverOptions Driver-specific options.
     *
     * @return bool
     */
    public function bindParam(
        string|int $param,
        mixed &$var,
        int $type = PDO::PARAM_STR,
        int $maxLength = 0,
        mixed $driverOptions = null,
    ): bool {
        unset($this->boundValues[$param]);
        $this->boundParams[$param] = &$var;
        return parent::bindParam($param, $var, $type, $maxLength, $driverOptions);
    }

    /**
     * Executes the statement with transparent cache read-through for SELECTs.
     *
     * @param  array<mixed>|null $params Bound values, overrides any prior bindValue() calls.
     * @return bool
     */
    public function execute(?array $params = null): bool
    {
        $this->reset();

        $info = $this->extractor->extract($this->queryString);

        // System-table queries always go straight to PDO.
        if (array_intersect($info['tables'], self::SYSTEM_TABLES) !== []) {
            return parent::execute($params);
        }

        // Transaction-active: bypass cache entirely; accumulate dirty tables for deferred invalidation.
        if ($this->txState->active) {
            $result = parent::execute($params);
            if ($result && $info['is_write'] && $info['tables'] !== []) {
                array_push($this->txState->dirtyTables, ...$info['tables']);
            }
            return $result;
        }

        // Write: execute, then bump the versions of affected tables.
        if ($info['is_write']) {
            $result = parent::execute($params);
            if ($result && $info['tables'] !== []) {
                self::bumpSafely($this->driver, $info['tables']);
            }
            return $result;
        }

        // Not a plain SELECT over application data, or a fetch mode the cache cannot reproduce: never cache.
        if (!$info['cacheable'] || !$this->canServeMode($this->statementFetchMode[0] ?? $this->fetchSettings->defaultFetchMode)) {
            return parent::execute($params);
        }

        // Versions are read before the query runs: a write racing with it bumps past them,
        // so whatever this execution stores is unreachable once that write is visible.
        try {
            $versions = $this->driver->versions(...$info['tables']);
            ksort($versions);
            $key    = $this->buildKey($this->queryString, $params ?? $this->currentBindings(), $versions);
            $cached = $this->driver->get($key);
        } catch (\Exception) {
            return parent::execute($params);
        }

        if ($cached !== null && isset($cached['columns'], $cached['rows'])) {
            $this->serve($cached, $params);
            return true;
        }

        if (!parent::execute($params)) {
            return false;
        }

        $payload = $this->capture();
        if ($payload !== null) {
            try {
                $this->driver->set($key, $payload, $this->defaultTtl);
            } catch (\Exception) {
                // A failed store only costs a future miss.
            }
            $this->serve($payload, $params);
        }

        return true;
    }

    /**
     * Bumps table versions, swallowing driver failures.
     *
     * The application's write has already succeeded; failing it because the
     * cache store is unavailable would report a false error. Entries cached
     * before the write then stay reachable until they expire.
     *
     * @since 6.1.1
     *
     * @internal Shared with CachingPdo.
     *
     * @param QueryCacheDriverInterface $driver Cache driver.
     * @param list<string>              $tables Written table names.
     *
     * @return void
     */
    public static function bumpSafely(QueryCacheDriverInterface $driver, array $tables): void
    {
        try {
            $driver->bump(...$tables);
        } catch (\Exception) {
            // See docblock: a failed bump must not fail a successful write.
        }
    }

    /**
     * Fetches the next row, from cache when the result set is cached.
     *
     * @param int $mode              PDO::FETCH_* mode.
     * @param int $cursorOrientation PDO::FETCH_ORI_* orientation.
     * @param int $cursorOffset      Offset for absolute/relative orientations.
     *
     * @return mixed Row in the requested shape, or false when no rows remain.
     */
    public function fetch(int $mode = PDO::FETCH_DEFAULT, int $cursorOrientation = PDO::FETCH_ORI_NEXT, int $cursorOffset = 0): mixed
    {
        [$mode, $args] = $this->resolveMode($mode, []);

        if ($this->hitColumns === null || $cursorOrientation !== PDO::FETCH_ORI_NEXT || !in_array($mode, self::ROW_MODES, true)) {
            $this->goLive();
            return parent::fetch($mode, $cursorOrientation, $cursorOffset);
        }

        if (!isset($this->hitRows[$this->cursor])) {
            return false;
        }

        return $this->shapeRow($this->hitRows[$this->cursor++], $mode);
    }

    /**
     * Returns all remaining rows, from cache when the result set is cached.
     *
     * @param  int   $mode  PDO::FETCH_* mode.
     * @param  mixed ...$args Additional fetch arguments forwarded to parent.
     * @return list<mixed>|array<mixed>
     */
    public function fetchAll(int $mode = PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        [$mode, $args] = $this->resolveMode($mode, $args);

        if ($this->hitColumns === null || !$this->canServeFetchAll($mode, $args)) {
            $this->goLive();
            return parent::fetchAll($mode, ...$args);
        }

        $rows         = array_slice($this->hitRows, $this->cursor);
        $this->cursor = count($this->hitRows);

        if ($mode === PDO::FETCH_COLUMN) {
            $column = (int) ($args[0] ?? 0);
            return array_map(static fn(array $row): mixed => $row[$column], $rows);
        }

        if ($mode === PDO::FETCH_KEY_PAIR) {
            $pairs = [];
            foreach ($rows as $row) {
                $pairs[$row[0]] = $row[1];
            }
            return $pairs;
        }

        return array_map(fn(array $row): array|object => $this->shapeRow($row, $mode), $rows);
    }

    /**
     * Returns one column of the next row, from cache when the result set is cached.
     *
     * @param int $column Zero-based column index.
     *
     * @return mixed Column value, or false when no rows remain.
     */
    public function fetchColumn(int $column = 0): mixed
    {
        if ($this->hitColumns === null || $column < 0 || $column >= count($this->hitColumns)) {
            $this->goLive();
            return parent::fetchColumn($column);
        }

        if (!isset($this->hitRows[$this->cursor])) {
            return false;
        }

        return $this->hitRows[$this->cursor++][$column];
    }

    /**
     * Returns the next row as an object, from cache for plain stdClass objects.
     *
     * @param string|null       $class           Class to instantiate.
     * @param array<int, mixed> $constructorArgs Constructor arguments.
     *
     * @return object|false Row object, or false when no rows remain.
     */
    public function fetchObject(?string $class = 'stdClass', array $constructorArgs = []): object|false
    {
        if ($this->hitColumns === null || ($class ?? 'stdClass') !== 'stdClass' || $constructorArgs !== []) {
            $this->goLive();
            return parent::fetchObject($class, $constructorArgs);
        }

        $row = $this->fetch(PDO::FETCH_OBJ);

        return is_object($row) ? $row : false;
    }

    /**
     * Iterates remaining rows in the statement's fetch mode, from cache when cached.
     *
     * @return Iterator<int, mixed>
     */
    public function getIterator(): Iterator
    {
        if ($this->hitColumns === null || !$this->canServeMode($this->resolveMode(PDO::FETCH_DEFAULT, [])[0])) {
            $this->goLive();
            return parent::getIterator();
        }

        return (function (): \Generator {
            while (($row = $this->fetch()) !== false) {
                yield $row;
            }
        })();
    }

    /**
     * Records the statement-level fetch mode, then applies it to the live statement.
     *
     * @param int   $mode    PDO::FETCH_* mode.
     * @param mixed ...$args Mode arguments (column index, class name, ...).
     *
     * @return true
     */
    public function setFetchMode(int $mode, mixed ...$args): true
    {
        $this->statementFetchMode = [$mode, array_values($args)];

        if ($this->hitColumns !== null && !$this->canServeMode($mode)) {
            $this->goLive();
        }

        return parent::setFetchMode($mode, ...$args);
    }

    /**
     * Returns the number of rows in the result set; for a cached SELECT, all its rows.
     *
     * @return int
     */
    public function rowCount(): int
    {
        return $this->hitColumns !== null ? count($this->hitRows) : parent::rowCount();
    }

    /**
     * Returns the number of columns in the result set.
     *
     * @return int
     */
    public function columnCount(): int
    {
        return $this->hitColumns !== null ? count($this->hitColumns) : parent::columnCount();
    }

    /**
     * Returns column metadata; a cached result set runs the real query first.
     *
     * @param int $column Zero-based column index.
     *
     * @return array<string, mixed>|false
     */
    public function getColumnMeta(int $column): array|false
    {
        $this->goLive();
        return parent::getColumnMeta($column);
    }

    /**
     * Frees the result set.
     *
     * @return bool
     */
    public function closeCursor(): bool
    {
        if ($this->hitColumns !== null) {
            $this->reset();
            return true;
        }

        return parent::closeCursor();
    }

    /**
     * Advances to the next rowset; a cached result always has exactly one.
     *
     * @return bool
     */
    public function nextRowset(): bool
    {
        return $this->hitColumns !== null ? false : parent::nextRowset();
    }

    /**
     * Returns the SQLSTATE of the last operation; a cache hit reports success.
     *
     * @return string|null
     */
    public function errorCode(): ?string
    {
        return $this->hitColumns !== null ? '00000' : parent::errorCode();
    }

    /**
     * Returns error information of the last operation; a cache hit reports success.
     *
     * @return array{0: string|null, 1?: int|string|null, 2?: string|null}
     */
    public function errorInfo(): array
    {
        return $this->hitColumns !== null ? ['00000', null, null] : parent::errorInfo();
    }

    /**
     * Captures the live result set in canonical form: column names plus numeric rows.
     *
     * Returns null, leaving the cursor untouched, when the driver cannot report
     * column names — the result is then simply not cached.
     *
     * @return array{columns: list<string>, rows: list<list<mixed>>}|null
     */
    private function capture(): ?array
    {
        $columns = [];

        try {
            for ($i = 0, $n = parent::columnCount(); $i < $n; $i++) {
                $meta = parent::getColumnMeta($i);
                if (!is_array($meta) || !isset($meta['name'])) {
                    return null;
                }
                $columns[] = (string) $meta['name'];
            }
        } catch (PDOException) {
            return null;
        }

        return ['columns' => $columns, 'rows' => parent::fetchAll(PDO::FETCH_NUM)];
    }

    /**
     * Switches the statement to serving the given canonical result set.
     *
     * @param array{columns: list<string>, rows: list<list<mixed>>} $payload Cached result set.
     * @param array<mixed>|null                                     $params  Parameters of the execute() call.
     *
     * @return void
     */
    private function serve(array $payload, ?array $params): void
    {
        $this->hitColumns = $payload['columns'];
        $this->hitRows    = $payload['rows'];
        $this->cursor     = 0;
        $this->hitParams  = $params;
    }

    /**
     * Replaces the cached result set with a live execution positioned at the same row.
     *
     * @return void
     *
     * @throws PDOException When re-executing the query fails and the connection uses ERRMODE_EXCEPTION.
     */
    private function goLive(): void
    {
        if ($this->hitColumns === null) {
            return;
        }

        $skip   = $this->cursor;
        $params = $this->hitParams;
        $this->reset();

        parent::execute($params);
        for ($i = 0; $i < $skip; $i++) {
            parent::fetch(PDO::FETCH_NUM);
        }
    }

    /**
     * Resolves FETCH_DEFAULT to the statement's or the connection's fetch mode.
     *
     * @param int         $mode Requested PDO::FETCH_* mode.
     * @param list<mixed> $args Requested mode arguments.
     *
     * @return array{int, list<mixed>} Effective mode and arguments.
     */
    private function resolveMode(int $mode, array $args): array
    {
        if ($mode !== PDO::FETCH_DEFAULT) {
            return [$mode, array_values($args)];
        }

        return $this->statementFetchMode ?? [$this->fetchSettings->defaultFetchMode, []];
    }

    /**
     * Returns true when a cached result can be served in the given default mode.
     *
     * @param int $mode Effective PDO::FETCH_* mode.
     *
     * @return bool
     */
    private function canServeMode(int $mode): bool
    {
        return in_array($mode, self::ROW_MODES, true) || $mode === PDO::FETCH_COLUMN || $mode === PDO::FETCH_KEY_PAIR;
    }

    /**
     * Returns true when fetchAll() can be served from cache with these arguments.
     *
     * @param int         $mode Effective PDO::FETCH_* mode.
     * @param list<mixed> $args Mode arguments.
     *
     * @return bool
     */
    private function canServeFetchAll(int $mode, array $args): bool
    {
        $columns = count($this->hitColumns ?? []);

        return match ($mode) {
            PDO::FETCH_ASSOC, PDO::FETCH_NUM, PDO::FETCH_BOTH, PDO::FETCH_OBJ => $args === [],
            PDO::FETCH_COLUMN   => count($args) <= 1 && (int) ($args[0] ?? 0) >= 0 && (int) ($args[0] ?? 0) < $columns,
            PDO::FETCH_KEY_PAIR => $args === [] && $columns === 2,
            default             => false,
        };
    }

    /**
     * Shapes one numeric row into the requested row mode, as PDO would.
     *
     * @param list<mixed> $row  Row values in column order.
     * @param int         $mode One of ROW_MODES.
     *
     * @return array<int|string, mixed>|object
     */
    private function shapeRow(array $row, int $mode): array|object
    {
        if ($mode === PDO::FETCH_NUM) {
            return $row;
        }

        $shaped = [];
        foreach ($this->columnNames() as $i => $name) {
            $shaped[$name] = $row[$i];
            if ($mode === PDO::FETCH_BOTH) {
                $shaped[$i] = $row[$i];
            }
        }

        return $mode === PDO::FETCH_OBJ ? (object) $shaped : $shaped;
    }

    /**
     * Returns the cached column names with the connection's ATTR_CASE applied.
     *
     * @return list<string>
     */
    private function columnNames(): array
    {
        return match ($this->fetchSettings->columnCase) {
            PDO::CASE_LOWER => array_map('strtolower', $this->hitColumns ?? []),
            PDO::CASE_UPPER => array_map('strtoupper', $this->hitColumns ?? []),
            default         => $this->hitColumns ?? [],
        };
    }

    /**
     * Returns the parameters execute() will use when called without an explicit array.
     *
     * @return array<string|int, mixed>
     */
    private function currentBindings(): array
    {
        $bindings = $this->boundValues;
        foreach ($this->boundParams as $param => $value) {
            $bindings[$param] = $value;
        }
        ksort($bindings);

        return $bindings;
    }

    /**
     * Builds a deterministic cache key from the SQL, its parameters and the read tables' versions.
     *
     * A write bumps a table's version, which rotates the key of every query
     * reading that table; entries under the old key are never read again.
     *
     * @param  string             $sql      Statement SQL.
     * @param  array<mixed>       $params   Effective parameters.
     * @param  array<string, int> $versions Version per read table, sorted by table name.
     * @return string
     */
    private function buildKey(string $sql, array $params, array $versions): string
    {
        return md5($sql . '|' . serialize($params) . '|' . serialize($versions));
    }

    /**
     * Drops any cached result set before each execute() call or when going live.
     *
     * @return void
     */
    private function reset(): void
    {
        $this->hitColumns = null;
        $this->hitRows    = [];
        $this->cursor     = 0;
        $this->hitParams  = null;
    }
}
