# Changelog

## [7.1.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v7.0.0...v7.1.0) (2026-12-31)


### Features

* **http:** tag errors logged by SafeErrorHandler with their origin and status ([292a247](https://github.com/rafalmasiarek/php-dashboard-kit/commit/292a2476e6dbf52e1be1177678e91fc656e89b31))
* tag SafeErrorHandler log entries with their origin and status ([c304771](https://github.com/rafalmasiarek/php-dashboard-kit/commit/c304771cccb69cde6fcc9bac918143162b2ee07c))

## [7.0.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v6.1.1...v7.0.0) (2026-12-31)


### ⚠ BREAKING CHANGES

* **deps:** PHP 8.2, psr/container 1.x and PHP-DI 6.x are no longer supported.
* **cache:** the query cache is disabled unless query_cache.driver is set ('pdo', a driver class name or a Closure). pdo.raw is now an alias of PDO::class instead of a second connection; the PDO cache driver opens its own connection lazily.
* **cache:** QueryCacheDriverInterface now exposes versions(), bump() and prune(); set() no longer takes tags and invalidate() is removed. PdoQueryCacheDriver stores data in _cache_entries/_cache_versions and accepts a lazy connection factory. SchemaStateManager no longer creates _query_cache/_table_version.

### Features

* **cache:** replace tag-based invalidation with per-table version counters ([10807d5](https://github.com/rafalmasiarek/php-dashboard-kit/commit/10807d542f76a281d4c0571bc9ed27eea9cd8963))
* **cache:** select query cache driver via config and default to null ([99eb04d](https://github.com/rafalmasiarek/php-dashboard-kit/commit/99eb04d1840e0d95de570dd8805fe94488bb47e0))


### Bug Fixes

* **cache:** classify statements by leading keyword and skip volatile, locking and catalog reads ([d17534e](https://github.com/rafalmasiarek/php-dashboard-kit/commit/d17534ecf42f4f3591eb0b39a08c0a4f0a26810b))
* **cache:** make cached results behave like live statements for every fetch API ([53acee7](https://github.com/rafalmasiarek/php-dashboard-kit/commit/53acee719bc9d83439c330417c56f0a7a95d54e4))
* **deps:** raise minimum slim, slim-psr7 and twig versions to patched releases ([274035d](https://github.com/rafalmasiarek/php-dashboard-kit/commit/274035d3e0437077b436f1bde2a186b47b3433f8))
* **deps:** require php-di 7.1.1 for PHP 8.3 without proxy-manager ([8711f52](https://github.com/rafalmasiarek/php-dashboard-kit/commit/8711f5296dc66458ce49c6ba1e94139ad6f6c13d))


### Build System

* **deps:** require PHP 8.3 and raise dependency floors ([e2d76d4](https://github.com/rafalmasiarek/php-dashboard-kit/commit/e2d76d4d797b1d575650f226653c31f78a52b66d))

## [6.1.1](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v6.1.0...v6.1.1) (2026-12-31)


### Bug Fixes

* rename includes to footer_includes in README.yml ([#85](https://github.com/rafalmasiarek/php-dashboard-kit/issues/85)) ([13aadb5](https://github.com/rafalmasiarek/php-dashboard-kit/commit/13aadb59b5e97deda29dc5e95bc01b125cb24e7d))


### Miscellaneous Chores

* **deps:** bump actions/checkout from 4 to 7 ([5e485c7](https://github.com/rafalmasiarek/php-dashboard-kit/commit/5e485c7d968ea6e2333ca74ed0035660e7035c34))
* **deps:** bump actions/checkout from 4 to 7 ([3c6f3c4](https://github.com/rafalmasiarek/php-dashboard-kit/commit/3c6f3c4071791fb2b27e9b73ecfedeb1edf52c99))
* **deps:** bump stefanzweifel/git-auto-commit-action from 5 to 7 ([10fb723](https://github.com/rafalmasiarek/php-dashboard-kit/commit/10fb72374a836ed6a1d2cf75c5adc1030ccd5781))
* **deps:** bump stefanzweifel/git-auto-commit-action from 5 to 7 ([e45e19a](https://github.com/rafalmasiarek/php-dashboard-kit/commit/e45e19a6ceff69b0245fc61d95d6348793a20ca7))

## [6.1.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v6.0.0...v6.1.0) (2026-11-02)


### Features

* add mail_sending plugin hook with isolated multi-listener dispatch ([5093d4a](https://github.com/rafalmasiarek/php-dashboard-kit/commit/5093d4ae80bb364384f965595ef49b45d17ffc24))
* **mail:** add mail_sending plugin hook with isolated multi-listener dispatch ([52eff8b](https://github.com/rafalmasiarek/php-dashboard-kit/commit/52eff8b5fb0eb7e19d7b5e2e2e7fbe0b7e415271))

## [6.0.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v5.4.2...v6.0.0) (2026-11-01)


### ⚠ BREAKING CHANGES

* **csrf:** a deployment that only sets APP_KEY (no CSRF_SECRET) will now fail at boot with "CSRF_SECRET environment variable is required."

### Bug Fixes

* **csrf:** read CSRF_SECRET instead of APP_KEY for the Csrf::class binding ([#79](https://github.com/rafalmasiarek/php-dashboard-kit/issues/79)) ([17ddf3b](https://github.com/rafalmasiarek/php-dashboard-kit/commit/17ddf3bab6326ee585fa9f2a11b2947007514159))


### Miscellaneous Chores

* **deps:** bump rafalmasiarek/csrf-token to ^1.7 ([#81](https://github.com/rafalmasiarek/php-dashboard-kit/issues/81)) ([7f9e2ec](https://github.com/rafalmasiarek/php-dashboard-kit/commit/7f9e2ece5e23b5668c2a5e3ffbb21763fea127dd))

## [5.4.2](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v5.4.1...v5.4.2) (2026-10-08)


### Bug Fixes

* **deps:** bump rafalmasiarek/http-client to ^3.0 ([#76](https://github.com/rafalmasiarek/php-dashboard-kit/issues/76)) ([e874a17](https://github.com/rafalmasiarek/php-dashboard-kit/commit/e874a175284131b408c1bf230ebf2561a323342e))

## [5.4.1](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v5.4.0...v5.4.1) (2026-10-07)


### Miscellaneous Chores

* **deps:** bump rafalmasiarek/dns-resolver to ^0.2.0 ([#74](https://github.com/rafalmasiarek/php-dashboard-kit/issues/74)) ([6d378c2](https://github.com/rafalmasiarek/php-dashboard-kit/commit/6d378c22953d5db826f9aded693296882a631e90))

## [5.4.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v5.3.1...v5.4.0) (2026-10-06)


### Features

* **mail:** wire TLS/DSN config and DeadLetterStoreInterface into SmtpDriver ([#72](https://github.com/rafalmasiarek/php-dashboard-kit/issues/72)) ([ba51443](https://github.com/rafalmasiarek/php-dashboard-kit/commit/ba51443de3e579da44123dd796538cbb10dc41f2))

## [5.3.1](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v5.3.0...v5.3.1) (2026-10-06)


### Bug Fixes

* **mail:** fall back to the server hostname for a malformed From address ([#70](https://github.com/rafalmasiarek/php-dashboard-kit/issues/70)) ([88e3860](https://github.com/rafalmasiarek/php-dashboard-kit/commit/88e3860e6fee56f4c6127e685543b29854960516))

## [5.3.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v5.2.0...v5.3.0) (2026-10-06)


### Features

* **mail:** add correlationId() for audit-log correlation, fix footer insertion ([#68](https://github.com/rafalmasiarek/php-dashboard-kit/issues/68)) ([e089d7b](https://github.com/rafalmasiarek/php-dashboard-kit/commit/e089d7bd7fca7519ffaa759a89ee3fc8ee78c664))

## [5.2.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v5.1.0...v5.2.0) (2026-10-06)


### Features

* **mail:** add cc/bcc, embed, customHeader, messageId, DKIM signing ([#66](https://github.com/rafalmasiarek/php-dashboard-kit/issues/66)) ([fb5b9bc](https://github.com/rafalmasiarek/php-dashboard-kit/commit/fb5b9bc942097435e7ec652184cee4057f1c35f1))

## [5.1.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v5.0.0...v5.1.0) (2026-10-06)


### Features

* **mail:** rewrite SmtpDriver on rafalmasiarek/mailer, add replyTo/attach/rawBody ([#64](https://github.com/rafalmasiarek/php-dashboard-kit/issues/64)) ([31adfc2](https://github.com/rafalmasiarek/php-dashboard-kit/commit/31adfc26256b029e3a9ffdc02e619c9a8e7ee598))

## [5.0.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.8.0...v5.0.0) (2026-10-05)


### ⚠ BREAKING CHANGES

* **clock:** rafalmasiarek\DashboardKit\Util\ClockInterface, SystemClock, and TimezoneClock are now under rafalmasiarek\DashboardKit\Utils\.

### Features

* **mail:** MailerInterface + generic email extension point ([#56](https://github.com/rafalmasiarek/php-dashboard-kit/issues/56)) ([1504cd7](https://github.com/rafalmasiarek/php-dashboard-kit/commit/1504cd71a3b16c024d77bdbe276dd1fadc09a6cf))


### Bug Fixes

* **clock:** move Clock classes from Util to Utils namespace ([#63](https://github.com/rafalmasiarek/php-dashboard-kit/issues/63)) ([84a7c8e](https://github.com/rafalmasiarek/php-dashboard-kit/commit/84a7c8ec47b890c0c7ff713b9ccff687ac407a5f))

## [4.8.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.7.0...v4.8.0) (2026-10-05)


### Features

* **clock:** add richer timezone-aware ClockInterface, TimezoneClock ([#59](https://github.com/rafalmasiarek/php-dashboard-kit/issues/59)) ([91f4ef0](https://github.com/rafalmasiarek/php-dashboard-kit/commit/91f4ef07d3637ff03a4f3bde25c5817b68f8a1c0))


### Bug Fixes

* **clock:** simplify TimezoneClock to a zero-config default ([#60](https://github.com/rafalmasiarek/php-dashboard-kit/issues/60)) ([d1554eb](https://github.com/rafalmasiarek/php-dashboard-kit/commit/d1554eb86d4708fd8cda501826f82f55b0a4cf22))

## [4.7.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.6.1...v4.7.0) (2026-10-05)


### Features

* **clock:** add PSR-20 ClockInterface, remove scattered raw DateTimeImmutable ([#57](https://github.com/rafalmasiarek/php-dashboard-kit/issues/57)) ([6b68154](https://github.com/rafalmasiarek/php-dashboard-kit/commit/6b68154391e761e6834c401e8846fbbaf6a4beff))

## [4.6.1](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.6.0...v4.6.1) (2026-10-05)


### Bug Fixes

* **schema:** move timestamps/soft_deletes defaults to a separate config key ([#54](https://github.com/rafalmasiarek/php-dashboard-kit/issues/54)) ([4bba194](https://github.com/rafalmasiarek/php-dashboard-kit/commit/4bba194c87599649e393190f73546d6589150c44))

## [4.6.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.5.0...v4.6.0) (2026-10-05)


### Features

* **model:** add max()/min()/sum() aggregates and joinOn()/leftJoinOn() ([#51](https://github.com/rafalmasiarek/php-dashboard-kit/issues/51)) ([4c526fb](https://github.com/rafalmasiarek/php-dashboard-kit/commit/4c526fbe362891a7618467423e6ca014f8dfdf20))
* **schema:** make timestamps/soft_deletes defaults app-configurable ([#52](https://github.com/rafalmasiarek/php-dashboard-kit/issues/52)) ([dc7967d](https://github.com/rafalmasiarek/php-dashboard-kit/commit/dc7967d42994c4a8d188219f75108a10c41d801c))

## [4.5.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.4.0...v4.5.0) (2026-10-05)


### Features

* **model:** add whereRaw() escape hatch for OR/subquery conditions ([#49](https://github.com/rafalmasiarek/php-dashboard-kit/issues/49)) ([48f0eee](https://github.com/rafalmasiarek/php-dashboard-kit/commit/48f0eee0ce8875b8bb6f7a8dd2971a0f42081843))

## [4.4.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.3.1...v4.4.0) (2026-10-05)


### Features

* **model:** support Raw values in QueryBuilder::update() ([#47](https://github.com/rafalmasiarek/php-dashboard-kit/issues/47)) ([c3e4710](https://github.com/rafalmasiarek/php-dashboard-kit/commit/c3e47101324e98298ac0e97474d43655a0e4d859))

## [4.3.1](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.3.0...v4.3.1) (2026-10-05)


### Bug Fixes

* **model:** correct PostgreSQL syntax in upsert()/insertOrIgnore() ([#45](https://github.com/rafalmasiarek/php-dashboard-kit/issues/45)) ([2b64688](https://github.com/rafalmasiarek/php-dashboard-kit/commit/2b64688b3bbd3149449bbb5bb874849cc51071ac))

## [4.3.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.2.0...v4.3.0) (2026-10-05)


### Features

* **model:** add QueryBuilder::upsert()/insertOrIgnore() for ad-hoc tables ([#43](https://github.com/rafalmasiarek/php-dashboard-kit/issues/43)) ([f41b4cb](https://github.com/rafalmasiarek/php-dashboard-kit/commit/f41b4cb8224f7d6a948b63ce9b3aebd126a6a2c2))

## [4.2.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.1.1...v4.2.0) (2026-10-05)


### Features

* **model:** add QueryBuilder::select() for explicit column lists ([#41](https://github.com/rafalmasiarek/php-dashboard-kit/issues/41)) ([b5d2b5d](https://github.com/rafalmasiarek/php-dashboard-kit/commit/b5d2b5db1157efe5acdc60ff6175f6ebc4ab0ec1))

## [4.1.1](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.1.0...v4.1.1) (2026-10-05)


### Bug Fixes

* **model:** add QueryBuilder::insert() for Model::on() tables ([#39](https://github.com/rafalmasiarek/php-dashboard-kit/issues/39)) ([e17d1bf](https://github.com/rafalmasiarek/php-dashboard-kit/commit/e17d1bfe75876ed4103775544f2569c722c1280c))

## [4.1.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.0.1...v4.1.0) (2026-10-05)


### Features

* **model:** add upsert, bulk update/delete, joins, raw expressions, dynamic tables ([#37](https://github.com/rafalmasiarek/php-dashboard-kit/issues/37)) ([fc141b2](https://github.com/rafalmasiarek/php-dashboard-kit/commit/fc141b2bff03a11c01603be52bc261dca67ceb1f))

## [4.0.1](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v4.0.0...v4.0.1) (2026-10-04)


### Bug Fixes

* **composer:** remove unused http-client requirement ([#35](https://github.com/rafalmasiarek/php-dashboard-kit/issues/35)) ([1b98025](https://github.com/rafalmasiarek/php-dashboard-kit/commit/1b98025a7cb589891d72de31dd14f4fb48b2d123))

## [4.0.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v3.0.0...v4.0.0) (2026-10-02)


### ⚠ BREAKING CHANGES

* **http:** rafalmasiarek\DashboardKit\Http\* (except RequestTimingMiddleware, SafeErrorHandler, HttpMessagePicker) and rafalmasiarek\DashboardKit\Dns\* no longer exist. Require rafalmasiarek/http-client ^1.0 and update imports to rafalmasiarek\HttpClient\* / rafalmasiarek\HttpClient\Dns\*.

### Features

* **http:** use rafalmasiarek/http-client instead of bundled src/Http and src/Dns ([#32](https://github.com/rafalmasiarek/php-dashboard-kit/issues/32)) ([29fafbb](https://github.com/rafalmasiarek/php-dashboard-kit/commit/29fafbba94b65e01e0492632fa5b08a3d3ca8221))
* **model:** add timestamps, soft deletes, and pruning to Model ([#33](https://github.com/rafalmasiarek/php-dashboard-kit/issues/33)) ([bb31c2e](https://github.com/rafalmasiarek/php-dashboard-kit/commit/bb31c2e182304a602b20d5a8307b002da64e3de5))

## [3.0.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v2.4.0...v3.0.0) (2026-10-01)


### ⚠ BREAKING CHANGES

* **http:** HttpClientInterface::request() returns HttpResponseInterface instead of the concrete HttpResponse class. Property access ($response->statusCode, ->error, ->body) no longer works — use the equivalent methods instead (getStatusCode(), getError(), getContent()). HttpResponse still exists, as a simple eager implementation of the new interface (useful for stubs/tests/synthetic responses), but CurlHttpClient no longer returns it for a real request — RetryStrategyInterface and ChunkedFileDownloader (and any other code type-hinting the old concrete class) must be updated to accept HttpResponseInterface.

### Features

* **http:** lazy, concurrent HTTP client, SSE, caching, throttling ([#30](https://github.com/rafalmasiarek/php-dashboard-kit/issues/30)) ([823868f](https://github.com/rafalmasiarek/php-dashboard-kit/commit/823868fa65175223aeae328282fedfee937e04b1))

## [2.4.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v2.3.0...v2.4.0) (2026-09-27)


### Features

* **http:** expose curl transport timing/target via HttpResponse ([#28](https://github.com/rafalmasiarek/php-dashboard-kit/issues/28)) ([384cacc](https://github.com/rafalmasiarek/php-dashboard-kit/commit/384caccd1072d6222c9c93e6eba62f90b29afe1b))

## [2.3.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v2.2.0...v2.3.0) (2026-09-19)


### Features

* **schema:** support PRAGMA statements for module sqlite config ([313dd88](https://github.com/rafalmasiarek/php-dashboard-kit/commit/313dd88ae640ed29cf2529685b1473123123ba8b))
* support PRAGMA statements for module sqlite config ([4d05283](https://github.com/rafalmasiarek/php-dashboard-kit/commit/4d05283b23a32194916525726e3e68cd79392a26))

## [2.2.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v2.1.0...v2.2.0) (2026-09-19)


### Features

* **http:** add centralized retry decorator for HTTP requests ([71ae5e4](https://github.com/rafalmasiarek/php-dashboard-kit/commit/71ae5e4cd951d59769370b9b685516317e62a11b))
* resumable-download safety, centralized retry, and redirect security hardening ([c5e1221](https://github.com/rafalmasiarek/php-dashboard-kit/commit/c5e1221bcdcbeb97a562231f46d3a848b4b57cf0))


### Bug Fixes

* **http:** strip credentials on cross-origin redirects, guard against private network targets ([b35312b](https://github.com/rafalmasiarek/php-dashboard-kit/commit/b35312b3a800e48b0a91f4e5217696e03c52ae7f))
* **http:** validate resumed downloads before appending to avoid corruption ([883d12d](https://github.com/rafalmasiarek/php-dashboard-kit/commit/883d12de80888868559d5038d68bdb62fd7afa1f))

## [2.1.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v2.0.0...v2.1.0) (2026-09-19)


### Features

* **log:** redact registered secrets from every log channel ([2e6706b](https://github.com/rafalmasiarek/php-dashboard-kit/commit/2e6706b1f62ec1f1057a61f520e6f0e9d8982dad))

## [2.0.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.4.0...v2.0.0) (2026-09-18)


### ⚠ BREAKING CHANGES

* **dns:** DnsResolverInterface adds resolveAAAA() and resolve(); existing implementers must add both methods. DnsAnswer's constructor gains a third parameter (authenticatedData), which is backward compatible for positional construction but changes the class shape.

### Features

* **dns:** add IPv6 resolution and DNSSEC AD-bit reporting ([#19](https://github.com/rafalmasiarek/php-dashboard-kit/issues/19)) ([05792e3](https://github.com/rafalmasiarek/php-dashboard-kit/commit/05792e3971acc2ed57b1300e5788799d2eb46760))

## [1.4.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.3.0...v1.4.0) (2026-09-17)


### Features

* add DNS resolver interface and DNS-aware HTTP client ([f5a004e](https://github.com/rafalmasiarek/php-dashboard-kit/commit/f5a004e9d937fce7979bb392a3daae102d49634b))
* **dns,http:** add pluggable DNS resolver interface and a DNS-aware curl client ([5df0438](https://github.com/rafalmasiarek/php-dashboard-kit/commit/5df0438371c8430a0fb81b98738fdd1c2af030ed))

## [1.3.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.2.0...v1.3.0) (2026-09-16)


### Features

* **csrf:** apply configured container defaults via setDefaults() ([#15](https://github.com/rafalmasiarek/php-dashboard-kit/issues/15)) ([f385014](https://github.com/rafalmasiarek/php-dashboard-kit/commit/f3850147c24c874ca39487fa8d09f12ad1d93078))

## [1.2.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.1.0...v1.2.0) (2026-09-16)


### Features

* **csrf:** wire real client IP through generation and validation ([1f30f8c](https://github.com/rafalmasiarek/php-dashboard-kit/commit/1f30f8c6caedb591e8d9f87a6035aba03c664024))
* **csrf:** wire real client IP through generation and validation ([5b556e6](https://github.com/rafalmasiarek/php-dashboard-kit/commit/5b556e68f9aedc727a73c3753c53a855da429420))

## [1.1.0](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.0.4...v1.1.0) (2026-09-16)


### Features

* flash messages for login_failed, password/email/profile updates, and inactivity logout ([7cde362](https://github.com/rafalmasiarek/php-dashboard-kit/commit/7cde362bcb3a4d2749d2d32767414a79c46262a0))
* flash messages for login_failed, password/email/profile updates, and inactivity logout ([00542bf](https://github.com/rafalmasiarek/php-dashboard-kit/commit/00542bfcaa0e2c940d9fb51498db1e9a5ee1cbf8))


### Miscellaneous Chores

* **deps:** pin authkit minimum to 2.1.2 ([90b1ed9](https://github.com/rafalmasiarek/php-dashboard-kit/commit/90b1ed91d40f5e44311d1edd37cd71ec28f5a841))

## [1.0.4](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.0.3...v1.0.4) (2026-09-15)


### Miscellaneous Chores

* **deps:** require real-ip-resolver ^2.3 ([74c14e3](https://github.com/rafalmasiarek/php-dashboard-kit/commit/74c14e3cce56cf90f0f1046039e80ebb574d2692))
* **deps:** require real-ip-resolver ^2.3 ([d1e0fa8](https://github.com/rafalmasiarek/php-dashboard-kit/commit/d1e0fa8f88bc04abafd01b528216e072b11834ac))

## [1.0.3](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.0.2...v1.0.3) (2026-09-13)


### Bug Fixes

* create SQLite storage directory if missing ([6d12181](https://github.com/rafalmasiarek/php-dashboard-kit/commit/6d12181877f72f558a11036e15f8766297e95bcc))
* create SQLite storage directory if missing ([7c1f048](https://github.com/rafalmasiarek/php-dashboard-kit/commit/7c1f048b4150775013a371cccaff1be52ffc469e))

## [1.0.2](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.0.1...v1.0.2) (2026-09-13)


### Miscellaneous Chores

* sync shared config ([#5](https://github.com/rafalmasiarek/php-dashboard-kit/issues/5)) ([8ace2d2](https://github.com/rafalmasiarek/php-dashboard-kit/commit/8ace2d2a0af1a56edec3618a089e30b5bbb73378))

## [1.0.1](https://github.com/rafalmasiarek/php-dashboard-kit/compare/v1.0.0...v1.0.1) (2026-09-13)


### Miscellaneous Chores

* bootstrap release-please manifest ([c55c58c](https://github.com/rafalmasiarek/php-dashboard-kit/commit/c55c58cbec113253865b607e5b2f88bd4465b625))
* **deps:** update php-di/php-di requirement from ^6.4 to ^6.4 || ^7.0 ([#2](https://github.com/rafalmasiarek/php-dashboard-kit/issues/2)) ([49b63bb](https://github.com/rafalmasiarek/php-dashboard-kit/commit/49b63bbf5ae1ab68a166732854e442032fd53b96))
* set release-please manifest to 1.0.0 ([63a4010](https://github.com/rafalmasiarek/php-dashboard-kit/commit/63a4010e145363b80ffeef5410cf24e6fee2a76f))
* sync shared config ([#1](https://github.com/rafalmasiarek/php-dashboard-kit/issues/1)) ([e720d7e](https://github.com/rafalmasiarek/php-dashboard-kit/commit/e720d7e7e6ef0560f0cad9ac66719f93fe6993e5))
* sync shared config ([#3](https://github.com/rafalmasiarek/php-dashboard-kit/issues/3)) ([9bf1fa6](https://github.com/rafalmasiarek/php-dashboard-kit/commit/9bf1fa66fcd485d1e4a457b91a8fa6401fd8e48b))
