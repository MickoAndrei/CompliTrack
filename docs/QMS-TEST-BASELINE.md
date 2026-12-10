# QMS test baseline

2026-12-01. A test name or an old report is not a current passing result.

## Isolation review before execution

`phpunit.xml` sets `APP_ENV=testing`, SQLite `:memory:` for default DB and forces `MONGODB_DATABASE=complitrack_unit_test_boot`; `phpunit.audit.xml` also forces `RUN_MONGODB_AUDIT_TESTS=1`. `config/database.php` selects `MONGODB_LOCAL_URI`/`MONGODB_LOCAL_DATABASE` or remote equivalents when `MONGODB_ACTIVE_ENVIRONMENT` is set, so the PHPUnit boot-name override alone does not establish the MongoDB target. No `.env` values or credentials were displayed. Cached configuration could also affect runtime selection; verify resolved target safely in a purpose-built isolated setup.

`QmsArchivesMongoTest`, `QmsAuditArchiveMongoTest`, and `OnlyOfficeMongoTest` require `RUN_MONGODB_AUDIT_TESTS=1`, create random named MongoDB databases and isolated `storage/framework/testing` directories, run migrations, then drop the test DB and remove their test directory in teardown. The guards compare the actual DB name and expected prefix; they do not by themselves prove the server is non-production. MongoDB transactions require a replica set; ONLYOFFICE tests fake parts of the editor HTTP service and real-service end-to-end tests have additional dependencies. Never run these destructive fixtures until the endpoint, its isolation, test credentials and target are independently verified. Live database inspection was not attempted because a verified read-only connection/identity was not established.

## Current execution

| Command / environment | Result | Observation |
|---|---|---|
| `php vendor/bin/phpunit --do-not-cache-result tests/Unit/QmsRepositoryAssignmentTest.php`, with process-only local MongoDB selection and `mongodb://127.0.0.1:1/?directConnection=true&serverSelectionTimeoutMS=1000`, database `complitrack_phase1_audit_no_server` | Interrupted; **not passed** | After approximately 15–20 seconds no test result appeared; interrupt returned PHPUnit 11.5.57 / PHP 8.2.12 and configuration path only. The local endpoint is intentionally unreachable and cannot be production; no database was contacted successfully. Exact stall cause is unknown; application bootstrap, extensions or process startup are possibilities, not established diagnosis. No fixture or assertion result obtained. |
| Prior phase `php artisan test --filter=QmsRepositoryAssignmentTest` | Interrupted; **not passed** | Previous transcript recorded no output after repeated waits; exact duration and blocking cause were not measured. This is historical, not a new execution. |
| MongoDB integration, browser, Flutter and full suite | Not run | No independently verified isolated MongoDB replica set or complete safe fixture setup established. |

## Existing tests and fixture concerns

- `tests/Unit/QmsRepositoryAssignmentTest.php` checks only `QmsRepositoryPolicy::assigned()` for home unit, another assigned unit, and inactive user; it does not cover direct document query, role 1, share, export or editor paths.
- `tests/Feature/QmsArchivesMongoTest.php:46` creates an auditor whose home department equals the audited department and expects working-note access; similar fixtures appear at lines 133, 249, 304, 726, 794 and 932. These are not valid evidence for V30 conflict-free auditor access. Some scenarios exercise dual responsibilities, so change fixture intent carefully rather than globally deleting home-unit access or weakening enforcement.
- `tests/Feature/QmsAuditArchiveMongoTest.php:124` explicitly includes home and other assigned departments; decide whether it is a negative COI test or invalid setup. `OnlyOfficeMongoTest` covers signed callbacks, scope changes and version collisions, but not a complete V30 class/COI matrix.
- `QmsDocumentRoutesTest` tests role/auth wrappers; `tests/Browser/qms-archives.cjs` exercises mocked browser responses. These are valuable but cannot establish record-level backend authorization or institutional approval.

## Safe next test sequence

1. Identify process stall without opening production connections: PHP/PHPUnit startup, application bootstrap and config cache with local isolated overrides and bounded timeouts; record output and elapsed time. Avoid `config:clear` or destructive cleanup as part of diagnosis unless workspace effects are understood.
2. Provision a distinct local test-only MongoDB replica set with no production credentials; confirm host, service identity and random test DB using non-secret checks; verify test fixture teardown boundaries. Run targeted unit, route and one scoped MongoDB test before broader suites.
3. Add or run adversarial matrices for COI, class/role/ID, counts, direct URLs, revocation across source and callback, active vs historical grants, immutable revisions and simultaneous updates. Then browser, device/offline, accessibility and performance tests as specified by QT-001–013. Record executed commands, results, skips and environment. QT-013 is outside this QMS-only audit and is not a QMS implementation failure.

## Batch B — startup and isolation diagnosis (2026-12-01)

All timings below are process wall-clock measurements from Python `time.monotonic()` with explicit per-command timeouts. The diagnostic environment used process-only overrides: `APP_ENV=testing`, `APP_CONFIG_CACHE` set to a nonexistent temporary path, `MONGODB_ACTIVE_ENVIRONMENT=local`, `MONGODB_LOCAL_URI=mongodb://127.0.0.1:1/?directConnection=true&serverSelectionTimeoutMS=1000`, `MONGODB_LOCAL_DATABASE=ct_unreachable_test`, `SESSION_DRIVER=array`, `CACHE_STORE=array`, `DB_CONNECTION=sqlite`, `DB_DATABASE=:memory:`, `MAIL_MAILER=array`, `QUEUE_CONNECTION=sync`, `RUN_MONGODB_AUDIT_TESTS=0`. This URI is a deliberately unreachable local sentinel, not a real test server; it contains no credentials. The sentinel test exercises no database-dependent behavior and does not validate integration isolation.

| Diagnostic | Elapsed / exit | Observed output / conclusion |
|---|---|---|
| `where.exe php` | 0.25 s / 0 | `C:\xampp\php\php.exe`. |
| `php -v` | 0.29 s / 0 | PHP 8.2.12 CLI, ZTS, x64. |
| `php --ini` | 0.21 s / 0 | `C:\xampp\php\php.ini`; no scanned additional ini files. |
| `php -m` | 0.21 s / 0 | Includes mongodb, PDO, pdo_sqlite, sqlite3, mbstring, openssl, curl, dom, xml and zip. Presence is not full version/compatibility certification. |
| `php -r` requiring `vendor/autoload.php` | 0.35 s / 0 | `autoload OK`; Composer autoload starts independently. |
| `php vendor/bin/phpunit --version` | 0.83 s / 0 | PHPUnit 11.5.57. |
| PHP script requiring autoload then `bootstrap/app.php` | 0.63 s / 0 | Application object created. |
| Same plus console kernel `bootstrap()` | 1.63 s / 0 | `bootstrapped`; no external service contacted by this script. |
| Autoload and construct `User` and `Audit` only, no Laravel bootstrap | 0.85 s / 0 | Both models constructed. |
| Autoload-only in-memory home-unit `QmsRepositoryPolicy::assigned()` invocation | 0.53 s / 0 | Returned `false` with no Laravel bootstrap or MongoDB query. This directly exercises the home-unit case, not the full PHPUnit test. |
| Redacted resolved-config probe after Laravel bootstrap | 1.18 s / 0 | `config_cached=no`; DSN equaled the intentionally unreachable sentinel; database equaled `ct_unreachable_test`; session and cache were `array`. Printed booleans/driver names only, no real credentials. |
| `php vendor/bin/phpunit --no-configuration --bootstrap vendor/autoload.php --do-not-cache-result --debug tests/Unit/QmsRepositoryAssignmentTest.php` | 19.43 s / 0 | Completed, test passed. No individual stage timestamps were collected. |
| `php vendor/bin/phpunit -c phpunit.xml --do-not-cache-result --debug tests/Unit/QmsRepositoryAssignmentTest.php` | 2.17 s / 0 | Completed; PHPUnit debug shows Laravel test `setUp`, test and `tearDown` all finished. |
| Same configured targeted run without `--debug`, otherwise same isolated overrides | 3.21 s / 0 | **OK (1 test, 3 assertions)**; PHPUnit reported 1.589 s and 30 MB. |

**Diagnosis:** PHP, Composer, PHPUnit and the explicitly configured Laravel bootstrap succeeded. `tests/Unit/QmsRepositoryAssignmentTest.php` extends `Tests\TestCase`, which inherits `Illuminate\Foundation\Testing\TestCase`; its normal PHPUnit `setUp()` bootstraps Laravel. Its current `assigned()` method operates on in-memory attributes and does not itself require a database or Laravel bootstrap, as the direct home-unit probe shows. A standalone PHPUnit test could avoid the application bootstrap, but this audit made no test/code change. The test passed twice in distinct PHPUnit modes, and the earlier stopped run had no result; slow/variable execution and an interruption near 15–20 s are consistent with the observed 19.43 s run, but **the root cause of the earlier stalls is not established**. No evidence proves MongoDB, configuration caching, external services or hardware was responsible. The target test proves only three assertions for this one folder policy path, not comprehensive COI isolation.

**Providers / dependencies:** `bootstrap/providers.php` registers `AppServiceProvider`; its `register()` is empty and `boot()` registers auth/provider, Sanctum, mail transport and a gate callback, with no direct MongoDB query visible. Laravel and package providers are bootstrapped by the framework; the successful sentinel run shows this target test completed without a reachable MongoDB server, not that no other test or request needs one. `config/session.php` and `config/cache.php` default to MongoDB, but this diagnostic resolves both to array; ONLYOFFICE explicitly uses file cache in `DocumentEditorController` and is not exercised. No external service, container or test replica set was started.

**Configuration cache:** `bootstrap/cache` contained `packages.php` and `services.php`, not the usual `config.php`, at inspection. `APP_CONFIG_CACHE` explicitly pointed to a nonexistent temporary path for every bootstrap/test diagnostic, and the redacted probe confirmed uncached config. This checks the diagnostic environment, not every possible future environment; a different existing config-cache path can override env selection. No config-clear command was run and no cache or `.env` file was modified.

## Database integration isolation gate — BLOCKED

No test-only MongoDB server identity, credentials/privileges or replica-set status have been established. The process-only sentinel resolves safely to an unreachable local endpoint, but it is **not** an isolated integration environment. `phpunit.audit.xml` enables the destructive fixture suite; it must not be used against the active configured server. `MONGODB_ACTIVE_ENVIRONMENT` selects local/remote URI **and database** in `config/database.php`, so PHPUnit's forced `MONGODB_DATABASE` may not determine the resolved target. In the integration fixtures, runtime database name is replaced with a random `complitrack_qms_test_`, `complitrack_plan_test_`, or `ct_onlyoffice_test_` name and teardown performs `drop()` after name/prefix checks. These checks do not prove the server itself or credentials are test-only. Existing fixture home-unit conflicts are documented above. Real transaction tests require a replica set; no server identity, credentials/permissions, authorized drop privilege, service topology or lack of production access has been independently verified. **Database-dependent tests remain blocked**; none was run or dropped.

To establish integration isolation later without overloading this machine: use an already available independently verified test-only replica set, explicit process-scoped URI/config-cache override and least-privilege test credentials; confirm resolved host/server identity and database, credential permissions, topology and no route to production using non-secret checks before enabling fixtures. Run one targeted test at a time and inspect guarded teardown before executing. Do not add containers, install large dependencies, print connection secrets, or run a production-target drop merely to make the suite work.
