# CompliTrack regression test report

## Executive summary

**Verdict: FAIL.** The full replica-set baseline finished with nine failing tests and one skipped test. Subsequent targeted tests verified fixes for five of those failures, but the full suite was not rerun after all fixes; four view assertions remain unresolved. This result does not establish that CompliTrack is regression-free.

Testing was performed on 25 November 2026 against commit `3c2a3b268aa8e89e091fcca895b2f76eef5c65f4` on `Development`, plus the pre-existing uncommitted working-tree changes and the fixes listed below. Windows, PHP 8.2.30, PHPUnit 11.5.57, Node 24.22.0, the installed Flutter SDK, headless Microsoft Edge, and disposable MongoDB 7.0 containers were used. The MongoDB replica-set tests were directed explicitly to `127.0.0.1:27030`; the standalone test instance used port 27029. Test classes created randomly named databases and synthetic records. No real audit records or protected QMS documents were intentionally modified.

The active workspace contains a partially integrated DPM checklist revision; the separate `CompliTrack-DPM-Checklist-Update` directory calls itself an integration candidate. Existing audit, ATL, CAR, QMS, notification, user management, reporting and settings tests were exercised, together with a new narrow DPM test. The DPM candidate describes known incomplete CAR attribution and history coverage. The test evidence does not establish end-to-end DPM/CAR lifecycle correctness, comprehensive security coverage, production-scale performance, or complete web/mobile compatibility.

The repository was already dirty, including changes to application files and `.tmp.driveupload` deletions and modifications. Existing changes were preserved. Test runs also produced ignored testing artifacts and additional untracked `.tmp.driveupload` files; these were left in place because the directory already contained user work. No database reset, development seeder, or cleanup against the configured development database was run.

## Test results

For replica-set commands, the process environment set `MONGODB_ACTIVE_ENVIRONMENT=local`, `MONGODB_LOCAL_URI=mongodb://127.0.0.1:27030/?replicaSet=rsreg&directConnection=true`, and `MONGODB_LOCAL_DATABASE=complitrack_regression_boot`. PHPUnit test cases override that boot database with randomly named isolated databases. Counts below are actual executions; a later targeted pass does not retroactively change a baseline result.

| Suite / command | Tests | Passed | Failed / errors | Skipped | Result and limitations |
|---|---:|---:|---:|---:|---|
| `php vendor/phpunit/phpunit/phpunit --no-progress` (initial `phpunit.xml`) | 264 | 114 | 3 / 0 | 147 | Opt-in MongoDB integration tests skipped. Three admin view assertions failed. |
| `php vendor/phpunit/phpunit/phpunit -c phpunit.audit.xml --no-progress --log-junit storage/framework/testing/regression-phpunit.xml` against standalone MongoDB | 264 | 235 | 25 / 3 | 1 | Baseline includes transaction errors because standalone MongoDB does not support the required transactions. Not an acceptable substitute for replica-set verification. |
| Same audit command with `--log-junit storage/framework/testing/regression-replica.xml`, against replica set | 265 | 255 | 9 / 0 | 1 | 4,217 assertions. Included new DPM test. Five failures were subsequently addressed and verified in targeted runs; four view assertions remain. Performance sample was skipped. |
| Audit config, `--filter 'SystemSettingsTest\|NotificationActivityMongoTest\|DpmChecklistRegressionTest\|AuditWorkflowMongoTest\|AtlWorkspaceMongoTest'` | 45 | 45 | 0 / 0 | 0 | 1,160 assertions after settings and index-test fixes. |
| Audit config, `tests/Feature/SystemSettingsTest.php` | 8 | 8 | 0 / 0 | 0 | 69 assertions; settings updates and maintenance recovery verified. |
| Audit config, `tests/Feature/QmsArchivesMongoTest.php --filter 'test_current_folder_department_shortcuts_metadata_and_latest_versions\|test_recent_contains_five_last_opened_files_for_the_current_user_and_rechecks_access'` | 2 | 2 | 0 / 0 | 0 | 59 assertions after correcting the stale Recent expectation. |
| Audit config, `tests/Feature/QmsArchivesMongoTest.php --filter test_development_scenarios_reuse_existing_atl_and_users_and_preserve_authorization` | 1 | 1 | 0 / 0 | 0 | 61 assertions; restored oversight and unrelated-audit exclusion verified. |
| `php vendor/phpunit/phpunit/phpunit tests/Feature/AuditeeDashboardViewTest.php --no-progress` | 3 | 3 | 0 / 0 | 0 | 25 assertions after oversight restoration. |
| Audit config, `tests/Feature/DpmChecklistRegressionTest.php` | 1 | 1 | 0 / 0 | 0 | 19 assertions; synthetic groups, recipient validation, legacy item and stale version. |
| `node --test tests/Unit/*.test.cjs tests/js/*.test.mjs` | 73 | 73 | 0 | 0 | Initial run was 72 passed / 1 failed: a timing assertion failed under concurrent load; it passed on an isolated retry and in the final full JS run. |
| `npm.cmd test` in `realtime` | 17 | 16 | 0 | 1 | MongoDB integration was separately executed below. |
| `RUN_MONGO_NOTIFICATION_TESTS=1` with isolated MongoDB URI, `node --test test/mongo.test.js` in `realtime` | 1 | 1 | 0 | 0 | Persisted notification delivered through an authenticated Socket.IO connection; duplicate insert remained deduplicated. |
| `npm.cmd run build` | — | — | 0 | — | Vite production build completed. |
| `flutter.bat test --no-pub` in `mobile` | 35 | 35 | 0 | 0 | Flutter unit/widget tests passed. No physical-device or live API test was performed. |
| `flutter.bat analyze --no-pub` in `mobile` | — | — | — | — | Did not finish after an extended run; stopped. A single-file analysis also did not finish and was stopped. Full analysis remains unverified. |
| `php -l` on `SettingsController.php`, `DpmChecklistRegressionTest.php`, `NotificationActivityMongoTest.php`, `SystemSettingsTest.php` | 4 files | 4 | 0 | 0 | No syntax errors. A full repository-wide PHP/JS syntax sweep was not run. |
| `node storage/framework/testing/dpm-regression/check.cjs` | 1 script / 2 widths | 2 widths | 0 | 0 | Rendered synthetic production Blade in headless Edge at 1440 and 390 px. Checked DPM opening, group-specific item/request visibility, switching, Escape and document overflow. Screenshots inspected: `storage/framework/testing/dpm-regression/dpm-1440.png` and `dpm-390.png`. This is not a live multi-user workflow. |

The existing browser scripts were inspected selectively; they were not all executed. The DPM browser harness initially clicked a table sorting button and timed out; correcting the harness selector produced the passing result above. Mobile authentication, session expiry, scanning/upload, live notifications and offline behavior were not exercised on a device. Full print/CSV parity, comprehensive focus/unsaved-change paths, cross-role HTTP permutations, large datasets, index performance and concurrency stress were not exhaustively tested.

## Defect register

### REG-001 — Settings updates return HTTP 500 after saving

- **Severity:** High. **Module:** Super Admin settings.
- **Reproduction:** As Super Admin, PATCH `/api/v1/settings` with `backupsEnabled` or `maintenanceEnabled` set to a valid boolean.
- **Expected:** Save the setting and return the updated public state successfully. **Actual:** The setting was saved, then the response failed with HTTP 500; administrators could not tell whether maintenance mode had changed.
- **Root cause:** `SettingsController::update` called `show` with one argument after `show` gained a required `DatabaseSwitchService` dependency.
- **Affected/fix:** `app/Http/Controllers/Api/V1/SettingsController.php`; inject and pass the service. `tests/Feature/SystemSettingsTest.php` now also checks the response includes `databaseSwitch`.
- **Verification:** Full isolated settings suite passed 8/8, including the maintenance recovery test; the related 45-test run also passed. **Status: fixed.**

### REG-002 — Authorized organizational oversight disappeared from auditee dashboard

- **Severity:** Medium. **Module:** Auditee dashboard / QMS oversight.
- **Reproduction:** Sign in as a synthetic department head with organizational responsibility and open `/auditee/dashboard`.
- **Expected:** The existing scoped, read-only organizational summary is displayed. **Actual:** Its heading and summary were absent even though the controller still computed the data.
- **Root cause:** A prior dashboard change removed the existing `auditee.organizational-oversight` include. The existing service controls eligible roles and organizational scope.
- **Affected/fix:** `resources/views/auditee/dashboard.blade.php`; restore the existing partial after the metric cards.
- **Verification:** Isolated QMS scenario passed 1/1 with 61 assertions, including absence of an unrelated returned audit; dashboard view suite passed 3/3. **Status: fixed.**

### REG-003 — Index integration test used the wrong MongoDB database

- **Severity:** Medium (test isolation). **Module:** Notification/index integration test.
- **Reproduction:** Run `test_additive_index_installer_is_idempotent_and_preserves_records` with a named active MongoDB target.
- **Expected:** Both the parent and child process use the random test database. **Actual:** The child overrode only `MONGODB_DATABASE`; named-target configuration took precedence, so it installed indexes in the isolated boot database and the assertion failed.
- **Root cause:** Child-process environment omitted the active target's URI and database. In an unsafe environment this could target an unintended database; this run explicitly pointed the target at a disposable container.
- **Affected/fix:** `tests/Feature/NotificationActivityMongoTest.php`; explicitly pass the current connection URI and random database through the named local target.
- **Verification:** Targeted index test passed 1/1 and related integration selection passed 45/45. **Status: fixed.**

### REG-004 — Recent documents test expected newly created, unopened files

- **Severity:** Low (test correctness). **Module:** QMS regression tests.
- **Reproduction:** Run `test_current_folder_department_shortcuts_metadata_and_latest_versions` with fresh fixtures.
- **Expected:** Recent contains files actually opened by the current user; this fixture has none. **Actual:** An older assertion expected four newly created files, while the API returned zero.
- **Root cause:** The expectation predates current `QmsRecentDocuments` behavior; the separate existing test explicitly verifies last-opened ordering and access rechecks.
- **Affected/fix:** `tests/Feature/QmsArchivesMongoTest.php`; expect zero with an explanatory comment, preserving the separate behavioral test.
- **Verification:** Both relevant QMS tests passed, 2/2 and 59 assertions. **Status: fixed.**

### REG-005 — Four remaining view-test failures

- **Severity:** Medium (unresolved verification). **Modules:** ATL dashboard/header/reports and Super Admin department management.
- **Reproduction:** Run the replica-set suite or `AdminPortalViewTest` and `SuperAdminDashboardMongoTest::test_management_routes_remain_super_admin_only_and_do_not_grant_audit_editing`.
- **Expected:** The tests expect `Requires My Attention`, `Open my profile`, `admin-reports`, and `Positions` in the respective pages. **Actual:** Those assertions fail against current rendered HTML; three fail in `AdminPortalViewTest`, one in the Super Admin test.
- **Root cause:** The observed markup differs from these expectations. Whether each is an intentional redesign or a missing user-facing function has not been fully established. Tests stop at the first failing assertion, so later assertions in those tests are not verified.
- **Affected files:** `tests/Feature/AdminPortalViewTest.php`, `tests/Feature/SuperAdminDashboardMongoTest.php`, and the corresponding views. **Fix:** none; assertions were not changed without establishing the intended behavior. **Status: unresolved.**

### REG-006 — JavaScript timing test sensitive to concurrent load

- **Severity:** Low (test reliability). **Module:** `tests/Unit/page-work.test.cjs`.
- **Reproduction:** Run the JS suite while several heavy PHP/Flutter/build processes are active. Its fixed 60 ms wait failed twice under load.
- **Expected:** Secondary work eventually runs after primary requests settle. **Actual:** The test observed zero calls before its short deadline under load; it subsequently passed in isolation and in the complete 73-test rerun.
- **Root cause:** Timing sensitivity is indicated by the fixed deadline and retry results; a product failure was not established. **Fix:** none. **Status:** intermittent test failure remains possible.

## Modified files

Changes made during this regression task:

- `app/Http/Controllers/Api/V1/SettingsController.php` — pass the required service when responding to settings updates.
- `resources/views/auditee/dashboard.blade.php` — restore the scoped oversight partial.
- `tests/Feature/SystemSettingsTest.php` — verify the settings response includes database-switch state.
- `tests/Feature/NotificationActivityMongoTest.php` — isolate the index-installation child process.
- `tests/Feature/QmsArchivesMongoTest.php` — align the Recent assertion with the separately verified opened-file behavior.
- `tests/Feature/DpmChecklistRegressionTest.php` — add isolated synthetic DPM membership, legacy, evidence and version checks.
- `REGRESSION_TEST_REPORT.md` — this report.

The ignored `storage/framework/testing/dpm-regression/` directory contains the synthetic browser fixture, harness and screenshots; JUnit output and review context were also written under `storage/framework/testing/`. The build and tests can create further ignored assets and temporary files. All other pre-existing changes remain outside this task's edits.

## Remaining issues and recommendations

- Resolve REG-005 against intended UI behavior, then rerun the complete PHP replica-set suite; the last full run predates the fixes above.
- Finish full Flutter analysis and exercise real mobile authentication, session handling, uploads, notifications and offline states.
- Complete DPM-specific end-to-end evidence, finding/CAR attribution, history, validation recovery, keyboard/focus, unsaved-state and multi-user concurrency checks. The candidate's notes identify incomplete per-item CAR attribution and DPM history; do not assume these are complete.
- Verify dashboards, report print/CSV parity, all RBAC ID manipulation cases, full QMS editor flows and performance with realistic synthetic datasets. Existing passing tests cover portions of these areas only.
- Qodo local review was not completed: automatic approval rejected submission of private source and regression context to the external Qodo service because the testing request did not explicitly authorize that export. No external submission was made.

## Final regression verdict

**FAIL.** A full baseline had failing tests, four view assertions remain unresolved, and the full suite has not been rerun after all fixes. Passing targeted and integration checks reduce risk for the verified paths but do not support a regression-free claim.
