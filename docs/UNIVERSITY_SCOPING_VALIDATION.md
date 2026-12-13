# Organization scoping validation — 2026-11-27

This is an implementation/test report, not a claim of university-wide deployment or pilot validation.

## Environment constraints

* The configured Atlas database could not be inspected: MongoDB server selection failed during the read-only schema inspection. No production data was modified.
* Local MongoDB was reachable. Integration runs explicitly selected its URI and used test-owned databases. Index-building QMS/ONLYOFFICE fixtures encountered MongoDB's minimum free-space protection (less than 524,288,000 bytes available). No existing database/files were removed and no storage safety setting was lowered.
* The initial complete suite also reported missing PHPMailer OAuth/constructor dependencies in the local vendor installation. These mail failures are outside this organization refactor.
* Qodo CLI and connected Qodo tools were unavailable. Qodo review could not run; local policy/diff review and tests are used, without claiming independent Qodo coverage.
* ONLYOFFICE service testing is explicitly skipped at the user's request: no ONLYOFFICE service is installed in this environment. It is excluded from CET pilot acceptance requirements. Existing optional integration authorization guards remain in place; no live editor integration is claimed as validated.

## Test evidence

Task-owned detailed logs are under `storage/framework/testing/organization-*.log` and are not institutional test records. All database tests below ran against guarded, randomly named local test databases, never the configured institutional database.

| Check | Result | Evidence |
| --- | --- | --- |
| Final organization, user-management and CET walkthrough integration rerun | **46 tests, 559 assertions passed** | `organization-confirmed.log` / `.xml` |
| Broader audit/workflow/CAR/directory/report/dashboard/notification/settings run | 120 tests, 2,361 assertions; 119 passed, one report fixture failure | `organization-verified.log` / `.xml`; the fixture omitted registry parents for additional departments. Corrected and covered by the passing final rerun above. |
| PHP unit suite | **30 tests, 197 assertions passed** | `organization-unit-final.log` |
| JavaScript suite | **58 tests passed** | `organization-js-confirmed.log`; one earlier timer test failed under load, then passed in isolation and in this full rerun. |
| Focused Flutter tests | **15 tests passed** | `organization-mobile-final.log`; department registry/form/model and directory access. Ran through the installed Flutter tool snapshot because the wrapper could not write its SDK cache lock. |
| Production web asset build | **Passed** | `organization-build-final.log` |
| Changed PHP syntax, registry JavaScript syntax and diff whitespace | **Passed** | 53 PHP files checked; `node --check public/js/organization-registry.js`; `git diff --check`. |

The ten organization tests use **synthetic future-scope fixtures**, separate from CET workflow regressions. They cover two campuses, three colleges, multiple units, all four administrative levels, scoped Admin creation without invented employment, cross-college Auditor/Department Head responsibilities, reviewer-specific sharing, cross-campus denial, explicit file grants inside private folders, report/dashboard/document filtering, disabled scopes, registry authorization and additive backfill/recovery (including preserving later manual changes).

The complete-suite attempt (`organization-complete.log` / `.xml`, 274 tests) did **not** pass. Its index-dependent QMS/ONLYOFFICE fixtures hit MongoDB's disk protection, and six mail tests encountered missing PHPMailer classes in the existing vendor installation. Three assertions in `AdminPortalViewTest` expect different text/hooks in templates unchanged by this refactor. Other failures during that earlier run were subsequently fixed, including missing fixture parent links, approval scope compatibility and an existing Settings response dependency error; the relevant suites were included in the later runs above. Do not interpret the blocked complete suite as a clean QMS/ONLYOFFICE regression result.

## Modified areas

The change includes the organization configuration, shared scope/backfill services, registry API and Super Admin UI, additive index migration/Artisan command, existing user/department/audit/QMS/ONLYOFFICE/report policy integration, registry-backed web/mobile choices, documentation and isolated regression fixtures/tests. Existing data models and endpoint interfaces remain compatible; audit assignment writes no longer create a rigid folder hierarchy.

The registry additionally supports Super Admin creation of scoped Admin accounts without requiring fictitious department membership. Explicit scopes are validated against active registered IDs; user update/create endpoints enforce the same Super Admin boundary as the dedicated scope endpoint.

## Outstanding operational work

The configured database must be reachable for ownership verification and reviewed backfill. Re-run the applicable integration suite when MongoDB has sufficient free space and the local mail dependencies are intact, excluding ONLYOFFICE service scenarios as requested. Verify browser interaction before CET pilot acceptance. Additional campuses/offices remain configuration capability; they are not approved or validated deployments.

**Readiness:** implemented and ready for configured-database review and CET pilot evaluation preparation. Final CET pilot acceptance is pending the operational checks above. No production migration, backfill, reseed, reset or data deletion was performed by this work.

## Modified files

All paths below are relative to the repository root. Test fixture changes provide explicit parent links in isolated test databases.

* `.env.example`
* `DOCUMENTATION.md`
* `README.md`
* `app/Console/Commands/BackfillOrganizations.php`
* `app/Http/Controllers/Api/V1/AuditPlanController.php`
* `app/Http/Controllers/Api/V1/DepartmentController.php`
* `app/Http/Controllers/Api/V1/DocumentEditorController.php`
* `app/Http/Controllers/Api/V1/OrganizationController.php`
* `app/Http/Controllers/Api/V1/QmsArchiveController.php`
* `app/Http/Controllers/Api/V1/QmsFolderController.php`
* `app/Http/Controllers/Api/V1/SettingsController.php`
* `app/Http/Controllers/Api/V1/UserController.php`
* `app/Http/Controllers/Web/AuditController.php`
* `app/Models/Department.php`
* `app/Models/User.php`
* `app/Services/AnnualAuditReport.php`
* `app/Services/AtlWorkspace.php`
* `app/Services/AuditAssignment.php`
* `app/Services/AuditPlanWorkflow.php`
* `app/Services/CarRegister.php`
* `app/Services/DocumentEditorAccess.php`
* `app/Services/OrganizationBackfill.php`
* `app/Services/OrganizationScope.php`
* `app/Services/QmsArchiveAccess.php`
* `app/Services/QmsAuditArchive.php`
* `app/Services/QmsCampusReferences.php`
* `app/Services/QmsCycleFolders.php`
* `app/Services/QmsCycleRepository.php`
* `app/Services/QmsFolderAccess.php`
* `app/Services/QmsRepositoryPolicy.php`
* `app/Services/ReportGeneratorService.php`
* `app/Services/RoleScopeService.php`
* `app/Services/SuperAdminDashboard.php`
* `app/Services/UserManagementPresenter.php`
* `app/Services/UserOrganization.php`
* `config/organization.php`
* `database/migrations/2026_11_27_000000_index_organization_registry.php`
* `docs/UNIVERSITY_ORGANIZATION_SCOPING.md`
* `docs/UNIVERSITY_SCOPING_VALIDATION.md`
* `mobile/lib/data/models/department_model.dart`
* `mobile/lib/data/repositories/department_repository.dart`
* `mobile/lib/presentation/screens/admin/admin_dashboard_screen.dart`
* `mobile/lib/presentation/screens/admin/admin_user_management_screen.dart`
* `mobile/lib/presentation/screens/admin/department_edit_form.dart`
* `mobile/lib/presentation/screens/admin/department_management_screen.dart`
* `mobile/lib/presentation/screens/admin/reports_view_screen.dart`
* `mobile/lib/presentation/screens/common/profile_screen.dart`
* `mobile/lib/presentation/screens/super_admin/super_admin_user_edit_form.dart`
* `mobile/lib/presentation/screens/super_admin/user_management_screen.dart`
* `mobile/test/department_edit_form_test.dart`
* `mobile/test/department_repository_test.dart`
* `public/js/organization-registry.js`
* `resources/js/icons.js`
* `resources/js/pages.js`
* `resources/js/qms-archives.js`
* `resources/views/components/qms-archives.blade.php`
* `resources/views/components/resource-page.blade.php`
* `resources/views/partials/sidebar.blade.php`
* `resources/views/super-admin/departments.blade.php`
* `resources/views/super-admin/organizations.blade.php`
* `routes/api.php`
* `routes/web.php`
* `tests/Feature/AtlWorkspaceMongoTest.php`
* `tests/Feature/AuditWorkflowMongoTest.php`
* `tests/Feature/CorrectiveActionsMongoTest.php`
* `tests/Feature/DirectorySummaryMongoTest.php`
* `tests/Feature/LiveRetestReportTest.php`
* `tests/Feature/NotificationActivityMongoTest.php`
* `tests/Feature/OrganizationScopeMongoTest.php`
* `tests/Feature/SuperAdminDashboardMongoTest.php`
* `tests/Feature/UserManagementMongoTest.php`
* `tests/Feature/WalkthroughRegressionTest.php`
* `tests/Support/AuthorizesAuditPlan.php`
* `tests/Support/ConfiguresPilotRegistry.php`
