<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Cache;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use rafalmasiarek\DashboardKit\Cache\SqlTableExtractor;

/**
 * Characterizes how SqlTableExtractor classifies statements and collects table names.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Cache
 *
 * @since 6.1.1
 */
#[CoversClass(SqlTableExtractor::class)]
final class SqlTableExtractorTest extends TestCase
{
    /**
     * Provides statements with the tables, write flag and cacheability they must produce.
     *
     * @since 6.1.1
     *
     * @return array<string, array{string, list<string>, bool, bool}>
     */
    public static function statementProvider(): array
    {
        return [
            // Plain reads.
            'simple select'              => ['SELECT * FROM users WHERE id = ?', ['users'], false, true],
            'join with aliases'          => ['SELECT u.* FROM users u JOIN user_tokens t ON t.user_id = u.id', ['users', 'user_tokens'], false, true],
            'comma-separated from'       => ['SELECT * FROM a, b AS bb, c', ['a', 'b', 'c'], false, true],
            'subquery in from'           => ['SELECT * FROM (SELECT * FROM short_links) x', ['short_links'], false, true],
            'subquery in where'          => ['SELECT * FROM users WHERE id IN (SELECT user_id FROM user_scopes)', ['users', 'user_scopes'], false, true],
            'backtick-quoted with alias' => ['SELECT * FROM `users` AS `u`', ['users'], false, true],
            'keyword inside literal'     => ["SELECT 'from ghosts' AS f FROM users", ['users'], false, true],
            'keyword in line comment'    => ["SELECT * FROM users -- JOIN ghosts\n WHERE id = 1", ['users'], false, true],
            'keyword in block comment'   => ['SELECT * FROM users /* JOIN ghosts */', ['users'], false, true],
            'select without tables'      => ['SELECT 1 + 1', [], false, false],
            'parenthesized select'       => ['(SELECT id FROM users) UNION (SELECT id FROM admins)', ['users', 'admins'], false, true],

            // Qualified and quoted names.
            'schema-qualified read'      => ['SELECT * FROM app.users', ['users'], false, true],
            'quoted qualified read'      => ['SELECT * FROM `app`.`users` u', ['users'], false, true],
            'quoted reserved word'       => ['SELECT * FROM `order`', ['order'], false, true],
            'schema-qualified write'     => ['UPDATE app.users SET name = ?', ['users'], true, false],

            // CTEs.
            'cte name is not a table'    => ['WITH x AS (SELECT * FROM users) SELECT * FROM x', ['users'], false, true],
            'recursive cte with columns' => ['WITH RECURSIVE t (n) AS (SELECT 1 UNION ALL SELECT n + 1 FROM t) SELECT * FROM t, users', ['users'], false, true],
            'cte before update'          => ['WITH x AS (SELECT id FROM banned) UPDATE users SET active = 0 WHERE id IN (SELECT id FROM x)', ['banned', 'users'], true, false],

            // Writes.
            'insert'                     => ['INSERT INTO short_links (code) VALUES (?)', ['short_links'], true, false],
            'replace'                    => ['REPLACE INTO short_links (code) VALUES (?)', ['short_links'], true, false],
            'insert from select'         => ['INSERT INTO a SELECT * FROM b', ['a', 'b'], true, false],
            'insert on duplicate update' => ['INSERT INTO t (a) VALUES (?) ON DUPLICATE KEY UPDATE a = VALUES(a)', ['t'], true, false],
            'update'                     => ['UPDATE short_links SET hits = hits + 1 WHERE code = ?', ['short_links'], true, false],
            'delete with join'           => ['DELETE l FROM short_links l JOIN short_domains d ON d.id = l.domain_id', ['short_links', 'short_domains'], true, false],

            // DDL invalidates what it changes.
            'truncate'                   => ['TRUNCATE TABLE users', ['users'], true, false],
            'truncate without table kw'  => ['TRUNCATE users', ['users'], true, false],
            'drop multiple if exists'    => ['DROP TABLE IF EXISTS a, `b`', ['a', 'b'], true, false],
            'drop temporary'             => ['DROP TEMPORARY TABLE tmp', ['tmp'], true, false],
            'alter add column'           => ['ALTER TABLE users ADD COLUMN x INT', ['users'], true, false],
            'alter rename to'            => ['ALTER TABLE users RENAME TO members', ['users', 'members'], true, false],
            'alter rename column'        => ['ALTER TABLE users RENAME COLUMN a TO b', ['users'], true, false],
            'rename tables'              => ['RENAME TABLE a TO b, c TO d', ['a', 'b', 'c', 'd'], true, false],
            'create table if not exists' => ['CREATE TABLE IF NOT EXISTS foo (id INT, ts TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, PRIMARY KEY (id))', [], true, false],
            'create temporary table'     => ['CREATE TEMPORARY TABLE tmp AS SELECT * FROM users', [], true, false],
            'create unique index'        => ['CREATE UNIQUE INDEX idx ON users (email)', [], true, false],
            'drop index on'              => ['DROP INDEX idx ON users', ['users'], true, false],
            'create view'                => ['CREATE VIEW v AS SELECT * FROM users', [], true, false],

            // Reads that must never be cached.
            'show columns'               => ['SHOW COLUMNS FROM users', ['users'], false, false],
            'describe'                   => ['DESCRIBE users', [], false, false],
            'explain'                    => ['EXPLAIN SELECT * FROM users', ['users'], false, false],
            'pragma'                     => ['PRAGMA table_info(users)', [], false, false],
            'information schema'         => ["SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_NAME = 'x'", ['columns'], false, false],
            'sqlite catalog'             => ["SELECT name FROM sqlite_master WHERE type = 'table'", ['sqlite_master'], false, false],
            'now function'               => ['SELECT * FROM jobs WHERE run_at <= NOW()', ['jobs'], false, false],
            'current_timestamp keyword'  => ['SELECT * FROM jobs WHERE run_at <= CURRENT_TIMESTAMP', ['jobs'], false, false],
            'rand order'                 => ['SELECT * FROM quotes ORDER BY RAND() LIMIT 1', ['quotes'], false, false],
            'sqlite now literal'         => ["SELECT * FROM jobs WHERE run_at <= datetime('now')", ['jobs'], false, false],
            'column named like function' => ['SELECT now_playing FROM tracks', ['tracks'], false, true],
            'for update'                 => ['SELECT * FROM users WHERE id = ? FOR UPDATE', ['users'], false, false],
            'for share'                  => ['SELECT * FROM users FOR SHARE', ['users'], false, false],
            'lock in share mode'         => ['SELECT * FROM users LOCK IN SHARE MODE', ['users'], false, false],
            'select into variable'       => ['SELECT id INTO @uid FROM users LIMIT 1', ['uid', 'users'], false, false],
        ];
    }

    /**
     * Asserts the extracted tables, write flag and cacheability for a statement.
     *
     * @since 6.1.1
     *
     * @param string       $sql       Statement under test.
     * @param list<string> $tables    Expected table names, in order of appearance.
     * @param bool         $isWrite   Expected write flag.
     * @param bool         $cacheable Expected cacheability.
     *
     * @return void
     */
    #[DataProvider('statementProvider')]
    public function testExtractsTablesWriteFlagAndCacheability(string $sql, array $tables, bool $isWrite, bool $cacheable): void
    {
        $result = (new SqlTableExtractor())->extract($sql);

        self::assertSame($tables, $result['tables']);
        self::assertSame($isWrite, $result['is_write']);
        self::assertSame($cacheable, $result['cacheable']);
    }
}
