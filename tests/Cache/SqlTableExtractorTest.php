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
     * Provides statements with the tables and write flag they must produce.
     *
     * @since 6.1.1
     *
     * @return array<string, array{string, list<string>, bool}>
     */
    public static function statementProvider(): array
    {
        return [
            'simple select'              => ['SELECT * FROM users WHERE id = ?', ['users'], false],
            'join with aliases'          => ['SELECT u.* FROM users u JOIN user_tokens t ON t.user_id = u.id', ['users', 'user_tokens'], false],
            'comma-separated from'       => ['SELECT * FROM a, b AS bb, c', ['a', 'b', 'c'], false],
            'subquery in from'           => ['SELECT * FROM (SELECT * FROM short_links) x', ['short_links'], false],
            'subquery in where'          => ['SELECT * FROM users WHERE id IN (SELECT user_id FROM user_scopes)', ['users', 'user_scopes'], false],
            'backtick-quoted with alias' => ['SELECT * FROM `users` AS `u`', ['users'], false],
            'keyword inside literal'     => ["SELECT 'from ghosts' AS f FROM users", ['users'], false],
            'keyword in line comment'    => ["SELECT * FROM users -- JOIN ghosts\n WHERE id = 1", ['users'], false],
            'keyword in block comment'   => ['SELECT * FROM users /* JOIN ghosts */', ['users'], false],
            'select without tables'      => ['SELECT 1 + 1', [], false],
            'insert'                     => ['INSERT INTO short_links (code) VALUES (?)', ['short_links'], true],
            'replace'                    => ['REPLACE INTO short_links (code) VALUES (?)', ['short_links'], true],
            'insert from select'         => ['INSERT INTO a SELECT * FROM b', ['a', 'b'], true],
            'update'                     => ['UPDATE short_links SET hits = hits + 1 WHERE code = ?', ['short_links'], true],
            'delete with join'           => ['DELETE l FROM short_links l JOIN short_domains d ON d.id = l.domain_id', ['short_links', 'short_domains'], true],
        ];
    }

    /**
     * Asserts the extracted tables and write flag for a statement.
     *
     * @since 6.1.1
     *
     * @param string       $sql     Statement under test.
     * @param list<string> $tables  Expected table names, in order of appearance.
     * @param bool         $isWrite Expected write flag.
     *
     * @return void
     */
    #[DataProvider('statementProvider')]
    public function testExtractsTablesAndWriteFlag(string $sql, array $tables, bool $isWrite): void
    {
        $result = (new SqlTableExtractor())->extract($sql);

        self::assertSame($tables, $result['tables']);
        self::assertSame($isWrite, $result['is_write']);
    }
}
