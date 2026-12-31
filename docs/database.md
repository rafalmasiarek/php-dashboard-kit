## Database schema

Declare tables directly in `module.php` under the `schema` key. On every boot the framework compares a hash of each table's definition against the stored hash — unchanged tables are skipped entirely. Changed or new tables are created (`CREATE TABLE IF NOT EXISTS`) and any new columns are added (`ALTER TABLE ADD COLUMN`). Columns are never dropped.

```php
// modules/notes/module.php
return [
    'title'  => 'Notes',
    'schema' => [
        'notes' => [
            'columns' => [
                'title'   => ['type' => 'string', 'null' => false],
                'body'    => ['type' => 'text'],
                'user_id' => ['type' => 'uuid', 'null' => false],
                'active'  => ['type' => 'tinyint', 'default' => 1],
            ],
            'indexes' => [
                ['columns' => ['user_id']],
            ],
        ],
    ],
    'render' => function ($req, $res, $args, $twig, $db, $container) { ... },
];
```

Every managed table automatically gets `id` (UUID `CHAR(36)`) and `created_at` (DATETIME, DEFAULT CURRENT_TIMESTAMP). Supported column types: `string`, `text`, `int`/`integer`, `bigint`, `tinyint`, `bool`/`boolean`, `decimal`, `float`, `datetime`, `date`, `json`, `uuid`.

### Tables outside modules

Tables that do not belong to any module can be declared at the top level of the config under `schema`:

```php
Dashboard::create($app, $container, [
    // ...
    'schema' => [
        'shared_settings' => [
            'columns' => [
                'key'   => ['type' => 'string', 'null' => false, 'unique' => true],
                'value' => ['type' => 'text'],
            ],
        ],
    ],
]);
```

### Table prefix

Add `table_prefix` to the config to namespace all managed tables. System tables (`_schema_state`, and the PDO cache driver's `_cache_entries` / `_cache_versions`) are never prefixed.

```php
Dashboard::create($app, $container, [
    'table_prefix' => 'app_',
    // module table "notes" → "app_notes"
]);
```

In handlers that build raw SQL, use `CachingPdo::table()` to apply the prefix consistently:

```php
$stmt = $db->prepare("SELECT * FROM `" . $db->table('notes') . "` WHERE id = ?");
```

The prefix is also available as `db.table_prefix` in the container.

### Seed data

Declare default rows under the `seed` key (top-level config or per-module). Each seed table is paired with a `match` column for the existence check — rows are inserted only when no matching record exists, making seeds idempotent on every boot.

```php
'seed' => [
    'users' => [
        'match'   => 'email',        // column used for the existence check before inserting
        'with_id' => true,           // auto-generate UUID for id if absent (default)
        'rows'    => [
            [
                'email'         => 'admin@example.com',
                'role'          => 'admin',
                'active'        => 1,
                'password_hash' => password_hash('secret', PASSWORD_BCRYPT),
            ],
        ],
    ],
    'api_scopes' => [
        'match'   => 'name',
        'with_id' => false,          // table uses AUTO_INCREMENT — skip UUID injection
        'rows'    => [
            ['name' => 'notes:read',  'description' => 'Read notes'],
            ['name' => 'notes:write', 'description' => 'Manage notes'],
        ],
    ],
],
```

`created_at` is never injected — the database fills it in via `DEFAULT CURRENT_TIMESTAMP`.

## Query cache

`PDO::class` in the container is a `CachingPdo`: one connection per request that can transparently cache SELECT results. **The cache is off by default** — with the `null` driver `CachingPdo` behaves as plain PDO (plain `PDOStatement`s, no SQL parsing, no result buffering) plus the `table()` helper.

### Enabling it

```php
'query_cache' => [
    'driver' => 'pdo',   // 'null' (default) | 'pdo' | driver class name | fn(ContainerInterface $c): QueryCacheDriverInterface
    'ttl'    => 300,     // seconds
],
```

| `driver` | Storage |
|---|---|
| `'null'` | None — caching disabled |
| `'pdo'` | `PdoQueryCacheDriver`: tables `_cache_entries` and `_cache_versions`, created on first use, on a **dedicated connection** opened only when the cache is first used |
| class name | Any `QueryCacheDriverInterface` implementation, resolved from the container |
| Closure | Factory receiving the container |

An invalid value fails fast in `Dashboard::create()` with an `InvalidArgumentException`.

### How invalidation works

Every write bumps a per-table version counter; every cached SELECT's key includes the versions of all tables it reads, read *before* the query runs. A write therefore rotates the key of every query on that table, and a result computed before a write can never be served after it — even when the read and the write race. Superseded entries are never read again and expire after the TTL.

| Statement | Behaviour |
|---|---|
| Plain SELECT over application tables | Served from cache, or executed and stored on a miss |
| INSERT / UPDATE / DELETE / REPLACE | Executed, then the written tables' versions are bumped |
| ALTER / DROP / TRUNCATE / RENAME | Executed, then the changed tables' versions are bumped |
| CREATE TABLE / CREATE INDEX | Executed; no bump (idempotent `IF NOT EXISTS` runs on every boot) |
| SELECT with `NOW()`, `CURRENT_TIMESTAMP`, `RAND()`, `UUID()`, `datetime('now')`, … | Never cached |
| `FOR UPDATE`, `FOR SHARE`, `LOCK IN SHARE MODE`, `SELECT … INTO` | Never cached |
| `SHOW`, `DESCRIBE`, `EXPLAIN`, `PRAGMA`, `information_schema`, SQLite catalog | Never cached |
| Inside a transaction | Reads bypass the cache; bumps are deferred to `commit()`, dropped on `rollBack()` |

`exec()`, `query()` and `prepare()`/`execute()` all go through the same rules, and schema-qualified names (`app.users`, `` `app`.`users` ``) are recognised.

A cache hit behaves exactly like an executed statement: `fetch()`, `fetchAll()`, `fetchColumn()`, `fetchObject()`, `foreach`, `rowCount()` and `columnCount()` in the `ASSOC`, `NUM`, `BOTH`, `OBJ`, `COLUMN` and `KEY_PAIR` modes (and `FETCH_DEFAULT` resolving to one of them). Other modes such as `FETCH_CLASS` or `FETCH_GROUP` transparently run the real query and continue from the same row.

If the cache store is unavailable, queries fall back to the database instead of failing; a write whose version bump fails still succeeds.

### Writing a driver

Implement `QueryCacheDriverInterface` (`get`, `set`, `versions`, `bump`, `flush`, `prune`). A driver must:

- increment versions atomically, and never let them decrease (not even on `flush()`);
- share state between web and CLI processes — otherwise a write from a cron job will not invalidate entries cached by PHP-FPM;
- never run statements on the application connection: its own queries would change connection state such as `lastInsertId()` between the application's statements.

### Pruning

Expired entries are not removed automatically. Call `prune()` periodically, e.g. from a scheduled task:

```php
$container->get(\rafalmasiarek\DashboardKit\Cache\QueryCacheDriverInterface::class)->prune();
```

### Upgrading from 6.x

- The cache is now disabled unless `query_cache.driver` is set; set `'driver' => 'pdo'` to keep database-backed caching.
- `pdo.raw` is an alias of `PDO::class` rather than a second connection.
- The old `_query_cache` and `_table_version` tables are no longer used or created and can be dropped.
- Custom drivers must implement the new `QueryCacheDriverInterface` (`versions()`, `bump()`, `prune()`; `set()` takes no tags; `invalidate()` is gone).
