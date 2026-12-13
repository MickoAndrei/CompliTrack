# University capability and CET pilot evaluation

> Current development behavior (2026-12-05): institutional registry enforcement is **Deferred � Pending Institutional Validation**. See [Organization governance deferral](ORGANIZATION_GOVERNANCE_DEFERRAL.md) for the centralized flag, immediately usable cluster memberships, preserved security boundaries and reactivation requirements. The pilot/verification requirements below describe the preserved strict implementation.

CompliTrack supports the hierarchy USTP → Campus → College / Administrative Office → Department / Organizational Unit. Initial implementation and evaluation remain limited to the College of Engineering and Technology, USTP Claveria. No university-wide deployment or validation is claimed. Future-scope automated tests use isolated synthetic records, not institutional pilot results.

## Architecture audit and compatibility decisions

The existing MongoDB relationships were traced through the models, controllers, services, migrations and tests before changes. `campuses`, `colleges` and `departments` already existed. Users, audits, compliance checks/CARs, archive documents and audit logs retain their existing IDs and reference fields. The attempted read-only inspection of the configured Atlas database failed during server selection; its current records could not be independently verified in this session. No production migration, reset, seed or deletion was run.

The original restrictions and dependencies were:

| Area | Original restriction / risk | Implementation |
| --- | --- | --- |
| RoleScopeService | Admin access selected departments by the literal college name CET | Registry IDs and assigned administrative scope |
| UserOrganization / UserController / UserManagementPresenter | CET-only organizational validation and account choices | Configured college/unit references; existing positional responsibilities retained |
| DepartmentController / web department forms | Static campus/college catalog and special CET creation rules | Registry parent resolution; stable parent links; configured choices |
| AuditAssignment / AuditPlanWorkflow | CET-only eligible units | Enabled verified registry units; plan authorization, scope and independence checks retained |
| AtlWorkspace / CarRegister / AnnualAuditReport | CET-wide record queries | Assigned reviewer/auditor boundaries and assigned administrative IDs |
| QmsRepositoryPolicy / QmsArchiveAccess / QmsFolderAccess | One selected CET repository; an ATL assignment unlocked its files | Independent administrative scope, membership, explicit document grants and audit evidence access |
| ONLYOFFICE | Unit derivation could inherit broad reviewer access | Shared authoritative document visibility; editing requires independent organizational/folder permission; callback checks retained |
| Notifications / reporting / dashboards | Depended on CET-specific shared scope queries | Shared server-side scope resolver; recipient-bound notification inboxes and destination authorization retained |
| Audit assignment writes | Implicitly created a rigid QMS cycle hierarchy | No implicit folder synchronization; existing folders and references preserved |
| Mobile account/department forms | Claveria-only requests and fixed university-wide campus choices | Registry-backed options and server-filtered directories |

Remaining CET names in `QmsArchiveMigration`, development importers, seeders, `config/qms.php` and historical documentation describe the existing pilot and legacy fixtures. These are not the runtime authorization boundary. Do not run legacy seeders or archive canonicalization to provision another campus. Legacy `QmsCycleRepository::sync()` remains an explicit compatibility operation; assignment writes no longer call it. Existing virtual cycle navigation remains a read-only outline.

## Registry and authorization contract

The existing `colleges` collection also represents administrative offices (`organizationType = administrative_office`). It references `campuses` through `campusId`; departments/organizational units reference their parent through `collegeId`. Labels are descriptive. Unit identity, ownership verification, activation and the parent registry determine availability.

`colleges.pilotEnabled` is the availability gate. Newly registered colleges/offices start **false**. The compatibility resolver recognizes only one existing pilot college using `config/organization.php`; ambiguous candidates fail closed. It does not create institutions. After the journaled backfill, explicit IDs/availability fields govern normal operation. Other colleges and campuses can be configured without application code changes, but must not be enabled as part of CET pilot evaluation.

Super Admin manages the registry at `/super-admin/organizations`. Registration, renaming, activation and scope assignment are audited; parent IDs and codes stay stable. There is no registry delete endpoint. The additive index migration protects new registry keys without rewriting legacy records. An administrator must resolve missing or ambiguous legacy ownership rather than merge organizations through ordinary edits.

An Admin can have `administrativeScopes` containing `{level, organizationId}` entries:

* `university`: the configured university key (`ustp`).
* `campus`: an existing active campus ID.
* `college`: an existing college/administrative office ID.
* `unit`: an existing department/organizational unit ID.

Scopes are combined and intersected with enabled configured organizations. An explicitly empty array revokes administrative access. Legacy Admins with no field retain the college represented by their existing explicit college assignment or linked home unit. An Admin with no resolvable assignment gains no inferred CET-wide scope. Review these legacy assignments and save explicit scopes before pilot acceptance.

The existing primary `roleId` interface remains intact. Positional responsibilities remain independent: an Auditor can be a Department Head for an organizational unit and audit another approved unit. Audit eligibility (`assignedDepartmentIds`) alone grants no unrestricted repository access. Auditors need a current bound audit and explicitly shared/linked evidence, or an explicit document grant. Reviewer assignments permit the assigned audit and its shared evidence; they do not enlarge administrative scope. Document viewing and editing are separate permissions. A reviewer outside their administrative scope can view permitted evidence without gaining editing rights.

The endpoints use the same authoritative query services for listings, details, downloads, versions, QMS context filtering, editor launch and callbacks. Dashboard/report projections use their corresponding scoped sources. Existing department IDs preserve traceability in reports, CARs, files, assignment snapshots and audit history.

## Safe migration and recovery

Super Admin can also create an Admin from the registry's Administrative scope form using a real account name/email and explicit scopes. Such an account needs no invented department membership. Only Super Admin can set administrative scopes through user creation, user updates or the dedicated scope endpoint; audit eligibility and employment membership remain separate.

Take the established encrypted backup before operational application. The new migration adds indexes only; it neither seeds organizations nor moves documents:

```powershell
php artisan migrate --path=database/migrations/2026_11_27_000000_index_organization_registry.php --force
php artisan organizations:backfill
```

Review the reported database, changes and unresolved ownership. Only then apply the reviewed backfill:

```powershell
php artisan organizations:backfill --apply
php artisan organizations:backfill
```

The backfill fills missing pilot availability/university/campus references and an unambiguous configured legacy cluster link on existing records. It never renames departments, changes existing parent IDs, replaces users, moves files or rewrites assignment/log history. It does not create campus records. Missing or conflicting campus ownership is reported for review through the registry. Repeated application produces no further changes. Field writes and recovery journal entries commit together in MongoDB transactions; use the existing replica-set/Atlas setup. Concurrent changes are preserved and reported.

`organization_backfill_journal` commits field-level recovery information atomically with each field write. Recovery previews by default and reverts only values still equal to what this backfill wrote:

```powershell
php artisan organizations:backfill --rollback
php artisan organizations:backfill --rollback --apply
```

Changed values are preserved and reported for manual reconciliation. Preserve the journal and normal backups. Rolling back the index migration removes only its named indexes; data recovery is a separate explicit command. An interrupted backfill can be rerun; no reset/reseed is needed.

## Verification and readiness

`tests/Feature/OrganizationScopeMongoTest.php` uses a randomly named database and synthetic organizations: two campuses, three colleges, six departments, four administrative levels, a cross-college Auditor/Department Head, an external audit reviewer, explicit document grants, unauthorized document/download/editor access, directory/dashboard/report filtering, disabled future scopes, registry authorization and idempotent backfill/recovery. Its teardown drops only its own randomly named database after verifying its exact name and prefix.

Legacy CET workflow fixture updates explicitly provide the registry parents and Admin assignments that production authorization now requires. They do not grant access by a fixture's college label. The synthetic tests and existing CET workflow regressions are separate from actual institutional pilot evaluation.

Validation results and limitations for this implementation are recorded in `UNIVERSITY_SCOPING_VALIDATION.md`. Pilot acceptance requires a successful configured-database ownership review, verified backup/backfill, explicit legacy Admin scope review, sufficient MongoDB disk space, and completed QMS regression tests. ONLYOFFICE service testing is excluded at the user's request because no service is installed here; it is not a CET pilot acceptance dependency. Existing optional integration access checks remain in place. These checks are operational dependencies, not evidence of deployment to other USTP units.
