<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache;

use Closure;
use PDO;
use PDOStatement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use rafalmasiarek\DashboardKit\Cache\CachingPdo;
use rafalmasiarek\DashboardKit\Cache\CachingStatement;
use rafalmasiarek\DashboardKit\Cache\FetchSettings;
use rafalmasiarek\DashboardKit\Tests\Cache\Fixtures\RecordingQueryCacheDriver;
use rafalmasiarek\DashboardKit\Tests\Cache\Fixtures\UserRow;

/**
 * Asserts a cache hit is indistinguishable from live execution for every fetch API.
 *
 * Each scenario runs once on a plain PDO connection and twice on CachingPdo (the
 * first run warms the cache, the second is a hit); the hit must return exactly
 * what plain PDO returned.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache
 *
 * @since 6.1.1
 */
#[CoversClass(CachingStatement::class)]
#[CoversClass(CachingPdo::class)]
#[CoversClass(FetchSettings::class)]
final class CachingStatementFetchTest extends TestCase
{
    /**
     * Query shared by all scenarios; duplicate `id` column on purpose.
     *
     * @var string
     */
    private const SQL = 'SELECT u.id, u.name, p.id AS post_id, u.id FROM users u JOIN posts p ON p.user_id = u.id WHERE u.id <= ? ORDER BY u.id, p.id';

    /**
     * Path of the temporary SQLite database file.
     *
     * @var string
     */
    private string $dbFile;

    /**
     * Creates the database shared by both connections.
     *
     * @since 6.1.1
     *
     * @return void
     */
    protected function setUp(): void
    {
        $this->dbFile = tempnam(sys_get_temp_dir(), 'dk-fetch-');

        $pdo = $this->plain();
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, name TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE posts (id INTEGER PRIMARY KEY, user_id INTEGER NOT NULL)');
        $pdo->exec("INSERT INTO users (name) VALUES ('ann'), ('bob'), ('cid')");
        $pdo->exec('INSERT INTO posts (user_id) VALUES (1), (1), (2), (3)');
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
     * Opens a plain PDO connection.
     *
     * @param array<int, mixed> $options Extra PDO options.
     *
     * @return PDO
     */
    private function plain(array $options = []): PDO
    {
        return new PDO('sqlite:' . $this->dbFile, null, null, $options + [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    /**
     * Opens a CachingPdo connection over the same database.
     *
     * @param RecordingQueryCacheDriver $driver  Cache driver.
     * @param array<int, mixed>         $options Extra PDO options.
     *
     * @return CachingPdo
     */
    private function caching(RecordingQueryCacheDriver $driver, array $options = []): CachingPdo
    {
        return new CachingPdo('sqlite:' . $this->dbFile, '', '', $options + [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION], $driver);
    }

    /**
     * Provides fetch scenarios as closures consuming an executed statement.
     *
     * @since 6.1.1
     *
     * @return array<string, array{Closure(PDOStatement): mixed}>
     */
    public static function scenarioProvider(): array
    {
        $drain = static function (PDOStatement $s, int $mode): array {
            $rows = [];
            while (($row = $s->fetch($mode)) !== false) {
                $rows[] = $row;
            }
            return $rows;
        };

        return [
            'fetch assoc'                => [static fn(PDOStatement $s) => $drain($s, PDO::FETCH_ASSOC)],
            'fetch num'                  => [static fn(PDOStatement $s) => $drain($s, PDO::FETCH_NUM)],
            'fetch both'                 => [static fn(PDOStatement $s) => $drain($s, PDO::FETCH_BOTH)],
            'fetch obj'                  => [static fn(PDOStatement $s) => $drain($s, PDO::FETCH_OBJ)],
            'fetch default'              => [static fn(PDOStatement $s) => $drain($s, PDO::FETCH_DEFAULT)],
            'fetchAll default'           => [static fn(PDOStatement $s) => $s->fetchAll()],
            'fetchAll assoc'             => [static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_ASSOC)],
            'fetchAll num'               => [static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_NUM)],
            'fetchAll both'              => [static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_BOTH)],
            'fetchAll obj'               => [static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_OBJ)],
            'fetchAll column'            => [static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_COLUMN)],
            'fetchAll column 1'          => [static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_COLUMN, 1)],
            'fetchColumn loop'           => [static function (PDOStatement $s): array {
                $values = [];
                while (($v = $s->fetchColumn(1)) !== false) {
                    $values[] = $v;
                }
                return $values;
            }],
            'fetchObject loop'           => [static function (PDOStatement $s): array {
                $rows = [];
                while (($row = $s->fetchObject()) !== false) {
                    $rows[] = $row;
                }
                return $rows;
            }],
            'foreach default mode'       => [static fn(PDOStatement $s) => iterator_to_array($s, false)],
            'setFetchMode assoc foreach' => [static function (PDOStatement $s): array {
                $s->setFetchMode(PDO::FETCH_ASSOC);
                return iterator_to_array($s, false);
            }],
            'setFetchMode column 1'      => [static function (PDOStatement $s): array {
                $s->setFetchMode(PDO::FETCH_COLUMN, 1);
                return $s->fetchAll();
            }],
            'columnCount'                => [static fn(PDOStatement $s) => $s->columnCount()],
            'fetch then fetchAll'        => [static fn(PDOStatement $s) => [$s->fetch(PDO::FETCH_NUM), $s->fetchAll(PDO::FETCH_ASSOC)]],
            'fetchAll then fetch'        => [static fn(PDOStatement $s) => [$s->fetchAll(PDO::FETCH_NUM), $s->fetch()]],
            'fetchAll class (live)'      => [static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_CLASS, UserRow::class)],
            'fetchAll group (live)'      => [static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_GROUP | PDO::FETCH_COLUMN)],
            'fetch, then class (live)'   => [static fn(PDOStatement $s) => [$s->fetch(PDO::FETCH_NUM), $s->fetchAll(PDO::FETCH_CLASS, UserRow::class)]],
            'fetchObject class (live)'   => [static fn(PDOStatement $s) => $s->fetchObject(UserRow::class)],
            'getColumnMeta name (live)'  => [static fn(PDOStatement $s) => $s->getColumnMeta(1)['name'] ?? null],
        ];
    }

    /**
     * Asserts a cache hit returns exactly what plain PDO returns for a fetch scenario.
     *
     * @since 6.1.1
     *
     * @param Closure(PDOStatement): mixed $consume Scenario consuming an executed statement.
     *
     * @return void
     */
    #[DataProvider('scenarioProvider')]
    public function testCacheHitMatchesPlainPdo(Closure $consume): void
    {
        $expected = $this->runScenario($this->plain(), $consume);

        $driver = new RecordingQueryCacheDriver();
        $pdo    = $this->caching($driver);
        $warm   = $this->runScenario($pdo, $consume);
        $hit    = $this->runScenario($pdo, $consume);

        self::assertEquals($expected, $warm);
        self::assertEquals($expected, $hit);
        self::assertSame(1, $driver->hits);
    }

    /**
     * Asserts ATTR_DEFAULT_FETCH_MODE given as a constructor option shapes cached rows.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testDefaultFetchModeOptionAppliesToCachedRows(): void
    {
        $options = [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC];
        $consume = static fn(PDOStatement $s) => $s->fetchAll();

        $expected = $this->runScenario($this->plain($options), $consume);
        $pdo      = $this->caching(new RecordingQueryCacheDriver(), $options);
        $this->runScenario($pdo, $consume);

        self::assertEquals($expected, $this->runScenario($pdo, $consume));
    }

    /**
     * Asserts ATTR_DEFAULT_FETCH_MODE changed after connecting shapes cached rows.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testDefaultFetchModeSetLaterAppliesToCachedRows(): void
    {
        $consume = static fn(PDOStatement $s) => $s->fetch();

        $plain = $this->plain();
        $plain->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_NUM);
        $expected = $this->runScenario($plain, $consume);

        $pdo = $this->caching(new RecordingQueryCacheDriver());
        $this->runScenario($pdo, $consume);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_NUM);

        self::assertEquals($expected, $this->runScenario($pdo, $consume));
    }

    /**
     * Asserts ATTR_CASE is applied to cached column names.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testColumnCaseAppliesToCachedRows(): void
    {
        $options = [PDO::ATTR_CASE => PDO::CASE_UPPER];
        $consume = static fn(PDOStatement $s) => $s->fetchAll(PDO::FETCH_ASSOC);

        $expected = $this->runScenario($this->plain($options), $consume);
        $pdo      = $this->caching(new RecordingQueryCacheDriver(), $options);
        $this->runScenario($pdo, $consume);

        self::assertEquals($expected, $this->runScenario($pdo, $consume));
    }

    /**
     * Asserts KEY_PAIR on a two-column query is served from cache like plain PDO.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testKeyPairIsServedFromCache(): void
    {
        $sql      = 'SELECT id, name FROM users ORDER BY id';
        $expected = $this->plain()->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);

        $driver = new RecordingQueryCacheDriver();
        $pdo    = $this->caching($driver);
        $pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR);

        self::assertSame($expected, $pdo->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR));
        self::assertSame(1, $driver->hits);
    }

    /**
     * Asserts a SELECT through query() is cached.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testQuerySelectGoesThroughCache(): void
    {
        $driver = new RecordingQueryCacheDriver();
        $pdo    = $this->caching($driver);

        $pdo->query('SELECT name FROM users ORDER BY id')->fetchAll();
        $rows = $pdo->query('SELECT name FROM users ORDER BY id', PDO::FETCH_COLUMN, 0)->fetchAll();

        self::assertSame(['ann', 'bob', 'cid'], $rows);
        self::assertSame(1, $driver->hits);
    }

    /**
     * Asserts a write through query() invalidates cached reads.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testQueryWriteInvalidatesCache(): void
    {
        $pdo = $this->caching(new RecordingQueryCacheDriver());
        $pdo->query('SELECT name FROM users ORDER BY id')->fetchAll();

        $pdo->query("UPDATE users SET name = 'ada' WHERE id = 1");

        self::assertSame(['ada', 'bob', 'cid'], $pdo->query('SELECT name FROM users ORDER BY id')->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Asserts a variable bound with bindParam() is part of the cache key.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testBindParamValueIsPartOfTheKey(): void
    {
        $pdo  = $this->caching(new RecordingQueryCacheDriver());
        $stmt = $pdo->prepare('SELECT name FROM users WHERE id = :id');
        $id   = 1;
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);

        $names = [];
        foreach ([1, 2, 1] as $id) {
            $stmt->execute();
            $names[] = $stmt->fetchColumn();
        }

        self::assertSame(['ann', 'bob', 'ann'], $names);
    }

    /**
     * Asserts rowCount() of a cached SELECT reports its rows, as MySQL does for buffered results.
     *
     * @since 6.1.1
     *
     * @return void
     */
    public function testRowCountOfCachedSelectReportsRows(): void
    {
        $pdo = $this->caching(new RecordingQueryCacheDriver());
        $this->runScenario($pdo, static fn(PDOStatement $s) => $s->fetchAll());

        $stmt = $pdo->prepare(self::SQL);
        $stmt->execute([2]);

        self::assertSame(3, $stmt->rowCount());
    }

    /**
     * Prepares and executes the shared query, then consumes it with a scenario.
     *
     * @param PDO                          $pdo     Connection to run on.
     * @param Closure(PDOStatement): mixed $consume Scenario.
     *
     * @return mixed Scenario result.
     */
    private function runScenario(PDO $pdo, Closure $consume): mixed
    {
        $stmt = $pdo->prepare(self::SQL);
        $stmt->execute([2]);

        return $consume($stmt);
    }
}
