<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache;

use PDO;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use rafalmasiarek\DashboardKit\Cache\CachingPdo;
use rafalmasiarek\DashboardKit\Cache\CachingStatement;
use rafalmasiarek\DashboardKit\Cache\Driver\ArrayQueryCacheDriver;
use rafalmasiarek\DashboardKit\Cache\Driver\PdoQueryCacheDriver;
use rafalmasiarek\DashboardKit\Tests\Cache\Fixtures\RecordingQueryCacheDriver;

/**
 * Characterizes CachingPdo read-through caching, invalidation and transaction handling.
 *
 * Uses a file-backed SQLite database so a second, plain PDO connection can change
 * data behind the cache's back: a stale read then proves the result came from cache.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache
 *
 * @since 6.1.1
 */
#[CoversClass(CachingPdo::class)]
#[CoversClass(CachingStatement::class)]
final class CachingPdoTest extends TestCase
{
    /**
     * Path of the temporary SQLite database file.
     *
     * @var string
     */
    private string $dbFile;

    /**
     * Connection under test.
     *
     * @var CachingPdo
     */
    private CachingPdo $pdo;

    /**
     * Plain connection used to change data without going through the cache layer.
     *
     * @var PDO
     */
    private PDO $backdoor;

    /**
     * Creates a fresh database with two tables and opens both connections.
     *
     * @since 6.1.1
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->dbFile = tempnam(sys_get_temp_dir(), 'dk-cache-');
        $dsn          = 'sqlite:' . $this->dbFile;
        $options      = [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION];

        $this->backdoor = new PDO($dsn, null, null, $options);
        $this->backdoor->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $this->backdoor->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, title TEXT NOT NULL)');
        $this->backdoor->exec('CREATE TABLE _schema_state (table_name TEXT PRIMARY KEY, schema_hash TEXT NOT NULL)');
        $this->backdoor->exec("INSERT INTO users (name) VALUES ('ann'), ('bob')");
        $this->backdoor->exec("INSERT INTO posts (title) VALUES ('hello')");

        $this->pdo = new CachingPdo($dsn, '', '', $options, new ArrayQueryCacheDriver());
    }

    /**
     * Removes the temporary database file.
     *
     * @since 6.1.1
     *
     * @return void
     */
    protected function tearDown(): void
    {
        @unlink($this->dbFile);
    }

    /**
     * Runs a prepared SELECT through the connection under test and returns all rows.
     *
     * @param string            $sql    Query to run.
     * @param array<int, mixed> $params Positional parameters.
     *
     * @return list<array<string, mixed>> Fetched rows.
     */
    private function select(string $sql, array $params = []): array
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Returns the names currently stored in users, read through the cache layer.
     *
     * @return list<string> User names ordered by id.
     */
    private function userNames(): array
    {
        return array_column($this->select('SELECT name FROM users ORDER BY id'), 'name');
    }

    /**
     * Asserts a repeated SELECT is served from cache.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testRepeatedSelectIsServedFromCache(): void
    {
        self::assertSame(['ann', 'bob'], $this->userNames());

        $this->backdoor->exec("UPDATE users SET name = 'changed' WHERE id = 1");

        self::assertSame(['ann', 'bob'], $this->userNames());
    }

    /**
     * Asserts different parameters are cached under different entries.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testDifferentParametersUseSeparateEntries(): void
    {
        self::assertSame([['name' => 'ann']], $this->select('SELECT name FROM users WHERE id = ?', [1]));
        self::assertSame([['name' => 'bob']], $this->select('SELECT name FROM users WHERE id = ?', [2]));
    }

    /**
     * Asserts values bound with bindValue() are part of the cache key.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testBoundValuesArePartOfTheKey(): void
    {
        $names = [];
        foreach ([1, 2] as $id) {
            $stmt = $this->pdo->prepare('SELECT name FROM users WHERE id = :id');
            $stmt->bindValue(':id', $id, PDO::PARAM_INT);
            $stmt->execute();
            $names[] = $stmt->fetchAll(PDO::FETCH_COLUMN)[0];
        }

        self::assertSame(['ann', 'bob'], $names);
    }

    /**
     * Asserts a prepared write invalidates cached reads of the written table.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testPreparedWriteInvalidatesTable(): void
    {
        $this->userNames();

        $this->pdo->prepare('INSERT INTO users (name) VALUES (?)')->execute(['cid']);

        self::assertSame(['ann', 'bob', 'cid'], $this->userNames());
    }

    /**
     * Asserts a write issued through exec() invalidates cached reads of the written table.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testExecWriteInvalidatesTable(): void
    {
        $this->userNames();

        $this->pdo->exec("UPDATE users SET name = 'ada' WHERE id = 1");

        self::assertSame(['ada', 'bob'], $this->userNames());
    }

    /**
     * Asserts a write to one table leaves cached reads of another table intact.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testWriteToOtherTableKeepsEntry(): void
    {
        $this->userNames();
        $this->backdoor->exec("UPDATE users SET name = 'changed' WHERE id = 1");

        $this->pdo->prepare('INSERT INTO posts (title) VALUES (?)')->execute(['second']);

        self::assertSame(['ann', 'bob'], $this->userNames());
    }

    /**
     * Asserts reads inside a transaction bypass the cache.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testReadsInsideTransactionBypassCache(): void
    {
        $this->userNames();
        $this->backdoor->exec("UPDATE users SET name = 'changed' WHERE id = 1");

        $this->pdo->beginTransaction();
        $names = $this->userNames();
        $this->pdo->rollBack();

        self::assertSame(['changed', 'bob'], $names);
    }

    /**
     * Asserts invalidation of tables written in a transaction waits for commit.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testCommitInvalidatesTablesWrittenInTransaction(): void
    {
        $this->userNames();

        $this->pdo->beginTransaction();
        $this->pdo->prepare('INSERT INTO users (name) VALUES (?)')->execute(['cid']);
        $this->pdo->commit();

        self::assertSame(['ann', 'bob', 'cid'], $this->userNames());
    }

    /**
     * Asserts a rolled-back transaction leaves cached entries in place.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testRollbackKeepsCachedEntries(): void
    {
        $this->userNames();
        $this->backdoor->exec("UPDATE users SET name = 'changed' WHERE id = 1");

        $this->pdo->beginTransaction();
        $this->pdo->prepare('INSERT INTO users (name) VALUES (?)')->execute(['cid']);
        $this->pdo->rollBack();

        self::assertSame(['ann', 'bob'], $this->userNames());
    }

    /**
     * Asserts system tables are always read from the database.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testSystemTablesAreNeverCached(): void
    {
        $this->backdoor->exec("INSERT INTO _schema_state VALUES ('users', 'a')");
        $this->select('SELECT schema_hash FROM _schema_state');

        $this->backdoor->exec("UPDATE _schema_state SET schema_hash = 'b'");

        self::assertSame([['schema_hash' => 'b']], $this->select('SELECT schema_hash FROM _schema_state'));
    }

    /**
     * Asserts a SELECT without detectable tables is never cached.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testSelectWithoutTablesIsNotCached(): void
    {
        $driver = new RecordingQueryCacheDriver();
        $pdo    = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);

        $stmt = $pdo->prepare('SELECT 1 + 1 AS n');
        $stmt->execute();

        self::assertSame([['n' => 2]], $stmt->fetchAll(PDO::FETCH_ASSOC));
        self::assertSame([], $driver->stored);
    }

    /**
     * Asserts the cache key depends on the versions of every table the query reads.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testKeyDependsOnVersionsOfAllReadTables(): void
    {
        $driver = new RecordingQueryCacheDriver();
        $pdo    = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);

        $stmt = $pdo->prepare('SELECT u.name FROM users u JOIN posts p ON p.id = u.id');
        $stmt->execute();
        $stmt->fetchAll();

        self::assertSame([['users', 'posts']], $driver->versionLookups);
    }

    /**
     * Asserts a result computed before a racing write is never served after it.
     *
     * The write and its version bump land between the reader's query and the
     * moment it stores the (now stale) result.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testRacingWriteNeverLeavesStaleEntryReachable(): void
    {
        $driver = new RecordingQueryCacheDriver();
        $pdo    = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);
        $writer = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);

        $driver->beforeNextSet = static function () use ($writer): void {
            $writer->prepare('UPDATE users SET name = ? WHERE id = 1')->execute(['ada']);
        };

        $stmt = $pdo->prepare('SELECT name FROM users ORDER BY id');
        $stmt->execute();
        self::assertSame(['ann', 'bob'], $stmt->fetchAll(PDO::FETCH_COLUMN));

        $stmt->execute();
        self::assertSame(['ada', 'bob'], $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Asserts a write through one connection invalidates reads cached by another sharing the store.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testWriteInvalidatesAcrossConnectionsSharingTheStore(): void
    {
        $driver = new ArrayQueryCacheDriver();
        $reader = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);
        $writer = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);
        $names  = static fn(): array => $reader->query('SELECT name FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN);

        $names();
        $writer->exec("UPDATE users SET name = 'ada' WHERE id = 1");

        self::assertSame(['ada', 'bob'], $names());
    }

    /**
     * Asserts reads and writes keep working while the cache store is unavailable.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testUnavailableStoreFallsBackToTheDatabase(): void
    {
        $driver = new RecordingQueryCacheDriver();
        $pdo    = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);
        $driver->failing = true;

        $pdo->prepare('INSERT INTO users (name) VALUES (?)')->execute(['cid']);
        $pdo->exec("UPDATE users SET name = 'ada' WHERE id = 1");
        $pdo->beginTransaction();
        $pdo->exec("UPDATE users SET name = 'bea' WHERE id = 2");
        $pdo->commit();

        self::assertSame(['ada', 'bea', 'cid'], $pdo->query('SELECT name FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Asserts a result is still served when only storing it fails.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testFailedStoreStillReturnsRows(): void
    {
        $driver = new RecordingQueryCacheDriver();
        $pdo    = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);
        $driver->beforeNextSet = static function () use ($driver): void {
            $driver->failing = true;
        };

        $stmt = $pdo->prepare('SELECT name FROM users ORDER BY id');
        $stmt->execute();

        self::assertSame(['ann', 'bob'], $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Asserts lastInsertId() survives the cache's own statements when a database-backed driver is used.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testLastInsertIdWithDatabaseBackedDriver(): void
    {
        $cacheDb = tempnam(sys_get_temp_dir(), 'dk-cache-store-');
        $driver  = new PdoQueryCacheDriver(new PDO('sqlite:' . $cacheDb));
        $pdo     = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);

        try {
            $pdo->query('SELECT name FROM users')->fetchAll();
            $pdo->prepare('INSERT INTO users (name) VALUES (?)')->execute(['cid']);

            self::assertSame('3', $pdo->lastInsertId());
            self::assertSame(['ann', 'bob', 'cid'], $pdo->query('SELECT name FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
        } finally {
            @unlink($cacheDb);
        }
    }

    /**
     * Asserts lastInsertId() reports the row inserted through the cache layer.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testLastInsertIdAfterPreparedInsert(): void
    {
        $this->userNames();

        $this->pdo->prepare('INSERT INTO users (name) VALUES (?)')->execute(['cid']);

        self::assertSame('3', $this->pdo->lastInsertId());
    }

    /**
     * Asserts DDL issued through exec() invalidates cached reads of the altered table.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testDdlInvalidatesAlteredTable(): void
    {
        self::assertSame([['id' => 1, 'name' => 'ann']], $this->select('SELECT * FROM users WHERE id = ?', [1]));

        $this->pdo->exec("ALTER TABLE users ADD COLUMN role TEXT NOT NULL DEFAULT 'member'");

        self::assertSame(
            [['id' => 1, 'name' => 'ann', 'role' => 'member']],
            $this->select('SELECT * FROM users WHERE id = ?', [1]),
        );
    }

    /**
     * Asserts dropping and recreating a table does not resurrect cached rows.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testDropTableInvalidatesTable(): void
    {
        $this->userNames();

        $this->pdo->exec('DROP TABLE users');
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');

        self::assertSame([], $this->userNames());
    }

    /**
     * Asserts idempotent CREATE TABLE IF NOT EXISTS on an existing table keeps its cached reads.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testCreateTableIfNotExistsKeepsEntries(): void
    {
        $this->userNames();
        $this->backdoor->exec("UPDATE users SET name = 'changed' WHERE id = 1");

        $this->pdo->exec('CREATE TABLE IF NOT EXISTS users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');

        self::assertSame(['ann', 'bob'], $this->userNames());
    }

    /**
     * Asserts a write to a schema-qualified table invalidates reads of the bare name.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testSchemaQualifiedWriteInvalidatesTable(): void
    {
        $this->userNames();

        $this->pdo->prepare('UPDATE main.users SET name = ? WHERE id = 1')->execute(['ada']);

        self::assertSame(['ada', 'bob'], $this->userNames());
    }

    /**
     * Asserts a time-dependent SELECT is never cached.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testTimeDependentSelectIsNotCached(): void
    {
        $driver = new RecordingQueryCacheDriver();
        $pdo    = new CachingPdo('sqlite:' . $this->dbFile, '', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);

        $stmt = $pdo->prepare("SELECT name FROM users WHERE ? < datetime('now') ORDER BY id");
        $stmt->execute(['2000-01-01']);

        self::assertSame(['ann', 'bob'], $stmt->fetchAll(PDO::FETCH_COLUMN));
        self::assertSame([], $driver->stored);
    }

    /**
     * Asserts table() applies the configured prefix.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testTableAppliesPrefix(): void
    {
        $pdo = new CachingPdo('sqlite::memory:', '', '', [], new ArrayQueryCacheDriver(), 300, 'app_');

        self::assertSame('app_users', $pdo->table('users'));
    }
}
