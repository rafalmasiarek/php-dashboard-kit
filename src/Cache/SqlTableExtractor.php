<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Cache;

/**
 * Extracts table names, write intent and cacheability from a SQL statement.
 *
 * Tokenizer-based, no external dependencies. The statement kind is decided by its
 * leading keyword (or the main keyword after a WITH clause), never by keywords
 * found later in the text, so `SELECT ... FOR UPDATE` or
 * `INSERT ... ON DUPLICATE KEY UPDATE` are not misread.
 *
 * Handles subqueries, JOIN qualifiers, comma-separated FROM lists, backtick-quoted
 * and schema-qualified identifiers. DDL statements report the tables whose
 * structure or contents they change, through a dedicated parser, so keywords
 * inside column definitions (e.g. ON UPDATE CURRENT_TIMESTAMP) are never taken
 * for table names.
 *
 * @package rafalmasiarek\DashboardKit\Cache
 */
final class SqlTableExtractor
{
    /**
     * Keywords that directly introduce a table name as the next token.
     *
     * @var list<string>
     */
    private const TABLE_INTRO = ['FROM', 'JOIN', 'UPDATE', 'INTO'];

    /**
     * Leading keywords of data-modifying statements.
     *
     * @var list<string>
     */
    private const WRITE_STATEMENTS = ['INSERT', 'UPDATE', 'DELETE', 'REPLACE'];

    /**
     * Leading keywords of DDL statements.
     *
     * @var list<string>
     */
    private const DDL_STATEMENTS = ['CREATE', 'ALTER', 'DROP', 'TRUNCATE', 'RENAME'];

    /**
     * Functions whose result depends on time, randomness or session state.
     *
     * Matched only when followed by an opening parenthesis.
     *
     * @var list<string>
     */
    private const VOLATILE_FUNCTIONS = [
        'NOW', 'SYSDATE', 'CURDATE', 'CURTIME', 'UTC_TIMESTAMP', 'UTC_DATE', 'UTC_TIME',
        'UNIX_TIMESTAMP', 'UNIXEPOCH', 'RAND', 'RANDOM', 'UUID', 'UUID_SHORT', 'LAST_INSERT_ID',
        'FOUND_ROWS', 'ROW_COUNT', 'CONNECTION_ID', 'DATABASE', 'SCHEMA', 'USER', 'SESSION_USER',
        'SYSTEM_USER', 'GET_LOCK', 'RELEASE_LOCK', 'IS_FREE_LOCK', 'IS_USED_LOCK', 'SLEEP',
        'BENCHMARK', 'NEXTVAL', 'LASTVAL', 'CHANGES', 'TOTAL_CHANGES', 'LAST_INSERT_ROWID',
    ];

    /**
     * Volatile SQL keywords usable without parentheses.
     *
     * @var list<string>
     */
    private const VOLATILE_KEYWORDS = [
        'CURRENT_TIMESTAMP', 'CURRENT_DATE', 'CURRENT_TIME', 'LOCALTIME', 'LOCALTIMESTAMP', 'CURRENT_USER',
    ];

    /**
     * Schemas holding server metadata rather than application data.
     *
     * @var list<string>
     */
    private const SYSTEM_SCHEMAS = ['information_schema', 'performance_schema', 'mysql', 'sys'];

    /**
     * SQLite catalog tables.
     *
     * @var list<string>
     */
    private const SYSTEM_TABLES = [
        'sqlite_master', 'sqlite_schema', 'sqlite_temp_master', 'sqlite_temp_schema', 'sqlite_sequence', 'sqlite_stat1',
    ];

    /**
     * Modifiers that may precede TABLE or INDEX in a DDL statement.
     *
     * @var list<string>
     */
    private const DDL_MODIFIERS = ['OR', 'REPLACE', 'TEMPORARY', 'ONLINE', 'OFFLINE', 'IGNORE', 'UNIQUE', 'FULLTEXT', 'SPATIAL'];

    /**
     * SQL reserved words that cannot appear as unquoted table or alias names.
     *
     * @var list<string>
     */
    private const RESERVED = [
        'SELECT', 'FROM', 'WHERE', 'JOIN', 'INNER', 'OUTER', 'LEFT', 'RIGHT', 'CROSS', 'FULL',
        'ON', 'AS', 'AND', 'OR', 'NOT', 'IN', 'IS', 'NULL', 'SET', 'VALUES', 'UPDATE', 'DELETE',
        'INSERT', 'INTO', 'HAVING', 'GROUP', 'BY', 'ORDER', 'LIMIT', 'OFFSET', 'UNION', 'ALL',
        'DISTINCT', 'WITH', 'CASE', 'WHEN', 'THEN', 'ELSE', 'END', 'OVER', 'PARTITION', 'REPLACE',
        'USING', 'NATURAL', 'EXISTS', 'BETWEEN', 'LIKE', 'REGEXP', 'INDEX', 'KEY', 'FORCE',
        'IGNORE', 'USE', 'STRAIGHT_JOIN', 'HIGH_PRIORITY', 'LOW_PRIORITY', 'DELAYED', 'RECURSIVE',
        'TRUE', 'FALSE', 'UNKNOWN', 'ASC', 'DESC', 'RETURNING', 'EXCEPT', 'INTERSECT', 'FOR',
        'LOCK', 'SHARE', 'MODE', 'DUPLICATE', 'IF', 'TABLE', 'TO', 'WINDOW', 'QUICK',
    ];

    /**
     * Extract table names, write intent and cacheability from a SQL statement.
     *
     * `is_write` means the statement changes the data or structure of the listed
     * tables, so cached reads of those tables must be invalidated; it is true for
     * INSERT/UPDATE/DELETE/REPLACE and for DDL. `cacheable` is true only for a plain
     * SELECT over application tables whose result depends solely on stored data:
     * no volatile functions, no locking reads, no SELECT ... INTO, no catalog tables.
     *
     * @param  string $sql Raw SQL, may contain ? or :name placeholders.
     * @return array{tables: list<string>, is_write: bool, cacheable: bool}
     */
    public function extract(string $sql): array
    {
        // SQLite's date('now') carries its volatility in a literal, which is stripped below.
        $usesNowLiteral = preg_match("/'now'/i", $sql) === 1;

        $sql    = $this->stripLiterals($sql);
        $sql    = $this->stripComments($sql);
        $tokens = $this->tokenize($sql);
        $upper  = array_map('strtoupper', $tokens);

        [$keyword, $cteNames] = $this->statementKeyword($tokens, $upper);

        if (in_array($keyword, self::DDL_STATEMENTS, true)) {
            return ['tables' => $this->ddlTables($tokens, $upper), 'is_write' => true, 'cacheable' => false];
        }

        $tables   = [];
        $touchesSystem = false;
        $n        = count($tokens);
        $i        = 0;

        while ($i < $n) {
            if (!in_array($upper[$i], self::TABLE_INTRO, true) || $this->isNonIntroUpdate($upper, $i)) {
                $i++;
                continue;
            }

            $i++; // advance past the intro keyword

            // Comma loop: collect one or more table names (FROM t1, t2, t3).
            while ($i < $n) {
                if ($tokens[$i] === '(') {
                    // Subquery or function — tables inside are found when the scan reaches their own FROM/JOIN.
                    break;
                }

                $relation = $this->parseRelation($tokens[$i]);
                if ($relation === null) {
                    break;
                }

                [$schema, $name] = $relation;
                $touchesSystem   = $touchesSystem || $this->isSystemRelation($schema, $name);
                $tables[]        = $name;
                $i++;

                // Skip optional alias: AS <alias> or bare <alias>.
                if ($i < $n && $upper[$i] === 'AS') {
                    $i += 2;
                } elseif (
                    $i < $n
                    && $tokens[$i] !== '('
                    && $tokens[$i] !== ','
                    && $this->isIdentifier($this->unquote($tokens[$i]))
                ) {
                    $i++;
                }

                if ($i < $n && $tokens[$i] === ',') {
                    $i++;
                } else {
                    break;
                }
            }
        }

        $tables = array_values(array_diff(array_unique($tables), $cteNames));

        $cacheable = $keyword === 'SELECT'
            && $tables !== []
            && !$touchesSystem
            && !$usesNowLiteral
            && !in_array('INTO', $upper, true)
            && !$this->isLockingRead($upper)
            && !$this->usesVolatileExpression($tokens, $upper);

        return [
            'tables'    => $tables,
            'is_write'  => in_array($keyword, self::WRITE_STATEMENTS, true),
            'cacheable' => $cacheable,
        ];
    }

    /**
     * Determines the statement's main keyword and the CTE names it declares.
     *
     * For `WITH ... AS (...) <stmt>` the main keyword is the first top-level
     * SELECT/INSERT/UPDATE/DELETE/REPLACE after the CTE definitions.
     *
     * @since 6.1.1
     *
     * @param list<string> $tokens Statement tokens.
     * @param list<string> $upper  Upper-cased tokens.
     *
     * @return array{string, list<string>} Main keyword (upper case, '' when none) and lower-cased CTE names.
     */
    private function statementKeyword(array $tokens, array $upper): array
    {
        $n = count($tokens);
        $i = 0;
        while ($i < $n && $tokens[$i] === '(') {
            $i++;
        }

        $first = $upper[$i] ?? '';
        if ($first !== 'WITH') {
            return [$first, []];
        }

        $cteNames = [];
        $depth    = 0;
        $previous = 'WITH';

        for ($i++; $i < $n; $i++) {
            $token = $tokens[$i];

            if ($token === '(') {
                $depth++;
            } elseif ($token === ')') {
                $depth--;
            } elseif ($depth === 0) {
                if (in_array($upper[$i], ['SELECT', ...self::WRITE_STATEMENTS], true)) {
                    return [$upper[$i], $cteNames];
                }

                $next = $tokens[$i + 1] ?? '';
                if (
                    in_array($previous, ['WITH', 'RECURSIVE', ','], true)
                    && $upper[$i] !== 'RECURSIVE'
                    && (strtoupper($next) === 'AS' || $next === '(')
                ) {
                    $cteNames[] = strtolower($this->unquote($token));
                }
            }

            if ($depth === 0 && $token !== ')') {
                $previous = $token === ',' ? ',' : $upper[$i];
            }
        }

        return ['', $cteNames];
    }

    /**
     * Returns true when UPDATE at $i is part of another clause rather than a table intro.
     *
     * Covers `ON DUPLICATE KEY UPDATE col = ...` and `SELECT ... FOR UPDATE`.
     *
     * @since 6.1.1
     *
     * @param list<string> $upper Upper-cased tokens.
     * @param int          $i     Index of the token being examined.
     *
     * @return bool
     */
    private function isNonIntroUpdate(array $upper, int $i): bool
    {
        return $upper[$i] === 'UPDATE' && $i > 0 && in_array($upper[$i - 1], ['KEY', 'FOR'], true);
    }

    /**
     * Returns true for locking reads (FOR UPDATE, FOR SHARE, LOCK IN SHARE MODE).
     *
     * @since 6.1.1
     *
     * @param list<string> $upper Upper-cased tokens.
     *
     * @return bool
     */
    private function isLockingRead(array $upper): bool
    {
        foreach ($upper as $i => $token) {
            $next = $upper[$i + 1] ?? '';
            if (($token === 'FOR' && ($next === 'UPDATE' || $next === 'SHARE')) || ($token === 'LOCK' && $next === 'IN')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Returns true when the statement calls a time-, random- or session-dependent expression.
     *
     * @since 6.1.1
     *
     * @param list<string> $tokens Statement tokens.
     * @param list<string> $upper  Upper-cased tokens.
     *
     * @return bool
     */
    private function usesVolatileExpression(array $tokens, array $upper): bool
    {
        foreach ($upper as $i => $token) {
            if (in_array($token, self::VOLATILE_KEYWORDS, true)) {
                return true;
            }
            if (($tokens[$i + 1] ?? '') === '(' && in_array($token, self::VOLATILE_FUNCTIONS, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Collects the tables whose structure or contents a DDL statement changes.
     *
     * Supports ALTER/DROP TABLE (incl. IF EXISTS, multi-table DROP and
     * ALTER ... RENAME TO), DROP INDEX ... ON, TRUNCATE [TABLE] and
     * RENAME TABLE a TO b[, c TO d]. CREATE yields none: it cannot change rows a
     * cached read has seen (IF NOT EXISTS on an existing table is a no-op, and a
     * new table has no cached entries), and idempotent CREATE TABLE IF NOT EXISTS
     * runs on every boot, so invalidating on it would flush the cache per request.
     * Other DDL (views, databases, triggers) yields none.
     *
     * @since 6.1.1
     *
     * @param list<string> $tokens Statement tokens.
     * @param list<string> $upper  Upper-cased tokens.
     *
     * @return list<string> Lower-cased table names.
     */
    private function ddlTables(array $tokens, array $upper): array
    {
        $n      = count($tokens);
        $tables = [];
        $i      = 0;
        while ($i < $n && $tokens[$i] === '(') {
            $i++;
        }

        $verb = $upper[$i] ?? '';
        $i++;

        if ($verb === 'CREATE') {
            return [];
        }

        if ($verb === 'TRUNCATE') {
            if (($upper[$i] ?? '') === 'TABLE') {
                $i++;
            }
            $this->collectRelation($tokens, $i, $tables);
        } elseif ($verb === 'RENAME') {
            if (($upper[$i] ?? '') === 'TABLE') {
                $i++;
                while ($i < $n) {
                    $this->collectRelation($tokens, $i, $tables);
                    if (($upper[$i] ?? '') === 'TO') {
                        $i++;
                        $this->collectRelation($tokens, $i, $tables);
                    }
                    if (($tokens[$i] ?? '') !== ',') {
                        break;
                    }
                    $i++;
                }
            }
        } else {
            while ($i < $n && in_array($upper[$i], self::DDL_MODIFIERS, true)) {
                $i++;
            }

            $object = $upper[$i] ?? '';
            $i++;

            if ($object === 'TABLE') {
                $this->skipIfExists($upper, $i);
                while ($i < $n) {
                    $this->collectRelation($tokens, $i, $tables);
                    if ($verb !== 'DROP' || ($tokens[$i] ?? '') !== ',') {
                        break;
                    }
                    $i++;
                }

                if ($verb === 'ALTER') {
                    for ($j = $i; $j < $n; $j++) {
                        if ($upper[$j] === 'RENAME' && !in_array($upper[$j + 1] ?? '', ['COLUMN', 'INDEX', 'KEY'], true)) {
                            $k = $j + 1;
                            if (in_array($upper[$k] ?? '', ['TO', 'AS'], true)) {
                                $k++;
                            }
                            $this->collectRelation($tokens, $k, $tables);
                            break;
                        }
                    }
                }
            } elseif ($object === 'INDEX') {
                for ($j = $i; $j < $n; $j++) {
                    if ($upper[$j] === 'ON') {
                        $k = $j + 1;
                        $this->collectRelation($tokens, $k, $tables);
                        break;
                    }
                }
            }
        }

        return array_values(array_unique($tables));
    }

    /**
     * Appends the relation at $i to $tables and advances $i past it, when it is one.
     *
     * @since 6.1.1
     *
     * @param list<string> $tokens Statement tokens.
     * @param int          $i      Current index, advanced on success.
     * @param list<string> $tables Collected table names.
     *
     * @return void
     */
    private function collectRelation(array $tokens, int &$i, array &$tables): void
    {
        $relation = isset($tokens[$i]) ? $this->parseRelation($tokens[$i]) : null;
        if ($relation !== null) {
            $tables[] = $relation[1];
            $i++;
        }
    }

    /**
     * Advances $i past an optional IF [NOT] EXISTS clause.
     *
     * @since 6.1.1
     *
     * @param list<string> $upper Upper-cased tokens.
     * @param int          $i     Current index, advanced past the clause.
     *
     * @return void
     */
    private function skipIfExists(array $upper, int &$i): void
    {
        if (($upper[$i] ?? '') !== 'IF') {
            return;
        }
        $i++;
        if (($upper[$i] ?? '') === 'NOT') {
            $i++;
        }
        if (($upper[$i] ?? '') === 'EXISTS') {
            $i++;
        }
    }

    /**
     * Parses a possibly schema-qualified, possibly backtick-quoted relation name.
     *
     * @since 6.1.1
     *
     * @param string $token Single token, e.g. `users`, app.users or `app`.`users`.
     *
     * @return array{string|null, string}|null Lower-cased schema (null when absent) and table name, or null when the token is not a relation name.
     */
    private function parseRelation(string $token): ?array
    {
        $part = '(`[^`]+`|[a-zA-Z_][a-zA-Z0-9_]*)';
        if (preg_match('/^(?:' . $part . '\.)?' . $part . '$/', $token, $m) !== 1) {
            return null;
        }

        $schema = $m[1] !== '' ? strtolower($this->unquote($m[1])) : null;
        $name   = $m[2];

        if (!str_starts_with($name, '`') && in_array(strtoupper($name), self::RESERVED, true)) {
            return null;
        }

        return [$schema, strtolower($this->unquote($name))];
    }

    /**
     * Returns true for server or SQLite catalog relations.
     *
     * @since 6.1.1
     *
     * @param string|null $schema Lower-cased schema, or null when unqualified.
     * @param string      $name   Lower-cased table name.
     *
     * @return bool
     */
    private function isSystemRelation(?string $schema, string $name): bool
    {
        return ($schema !== null && in_array($schema, self::SYSTEM_SCHEMAS, true))
            || in_array($name, self::SYSTEM_TABLES, true);
    }

    /**
     * Replace single- and double-quoted string literals with empty placeholders.
     *
     * Prevents SQL keywords inside string values from being misread as table-intro
     * keywords (e.g. a value like "FROM users" inside a LIKE clause).
     *
     * @param  string $sql
     * @return string
     */
    private function stripLiterals(string $sql): string
    {
        $sql = preg_replace("/'(?:[^'\\\\]|\\\\.)*'/", "''", $sql) ?? $sql;
        $sql = preg_replace('/"(?:[^"\\\\]|\\\\.)*"/', '""', $sql) ?? $sql;
        return $sql;
    }

    /**
     * Remove SQL line comments (--) and block comments (/* … * /).
     *
     * @param  string $sql
     * @return string
     */
    private function stripComments(string $sql): string
    {
        $sql = preg_replace('/--[^\n]*/', ' ', $sql) ?? $sql;
        $sql = preg_replace('/\/\*.*?\*\//s', ' ', $sql) ?? $sql;
        return $sql;
    }

    /**
     * Split the SQL into meaningful tokens.
     *
     * Matches (in priority order):
     *   1. Optionally qualified names, each part bare or backtick-quoted: users,
     *      `users`, app.users, `app`.`users` — kept as one token so a qualified
     *      column reference (users.id) is rejected by isIdentifier (dot present).
     *   2. Parentheses and commas — structural delimiters.
     *
     * @param  string     $sql
     * @return list<string>
     */
    private function tokenize(string $sql): array
    {
        $part = '(?:`[^`]*`|[a-zA-Z_\x80-\xff][a-zA-Z0-9_\x80-\xff]*)';

        preg_match_all('/' . $part . '(?:\.' . $part . ')?|\(|\)|,/', $sql, $matches);

        return $matches[0];
    }

    /**
     * Strip surrounding backticks from a token.
     *
     * @param  string $token
     * @return string
     */
    private function unquote(string $token): string
    {
        return (str_starts_with($token, '`') && str_ends_with($token, '`'))
            ? substr($token, 1, -1)
            : $token;
    }

    /**
     * Return true when the (already unquoted) token is a valid table or alias name.
     *
     * Rejects SQL reserved words and qualified references (tokens containing a dot,
     * which are column references like users.id).
     *
     * @param  string $name Unquoted token.
     * @return bool
     */
    private function isIdentifier(string $name): bool
    {
        return !str_contains($name, '.')
            && (bool) preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $name)
            && !in_array(strtoupper($name), self::RESERVED, true);
    }
}
