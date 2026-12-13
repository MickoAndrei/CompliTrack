# Organization Registry governance deferral

Status: **Deferred — Pending Institutional Validation** (2026-12-05).

Current audit-team behavior: active auditors can be selected for a plan without a preassigned auditee unit; schedule choices are limited to that plan's selected team. The current eligibility service does not exclude an auditor based on home unit or recorded conflict. Independence review remains an operational responsibility. This update supersedes contrary historical statements below.

This development configuration supersedes the V76/V77 institutional membership gates and the earlier pilot-availability requirements in `UNIVERSITY_ORGANIZATION_SCOPING.md`. It does not claim institutional approval or completion of those requirements. No unrelated milestone, including Milestone 6, is advanced.

## Configuration and operational behavior

`ORGANIZATION_INSTITUTIONAL_GOVERNANCE_ENABLED=false` is the default in `config/organization.php` and `.env.example`. Only deployment configuration controls this flag; request parameters cannot change it. After changing a cached environment, rebuild or clear the Laravel configuration cache using the normal deployment procedure.

An active Super Admin can register clusters without a source document, register organizations, select a current cluster, rename organizations, and archive or restore records. Existing basic role restrictions remain: an ATL, Auditor, or Auditee cannot modify the registry or their own privileged account assignments. Campus and university System-office relationships are recorded by ID. Colleges and units inherit campus membership. Cluster names, including A or B, have no special meaning in access decisions.

The current recorded relationship takes operational effect immediately. An active ATL with a registered cluster assignment gets administrative access through the cluster's active campus and System office memberships. Eligible departments and offices inherit campus membership. Saved manual scopes are ignored while the ATL has a registered cluster assignment. Other Admins can still use explicit administrative scopes. Active registered colleges no longer require `pilotEnabled=true`, and structurally registered units no longer require institutional ownership verification. Unclassified legacy units, missing parents, inactive organizations, foreign-university records and absent account scope do not acquire authority from this setting. Campus-based audit planning still requires a campus with eligible child units.

Name-only and unchanged-membership saves do not append versions. Changing or clearing a cluster appends a relationship, links its predecessor, updates the pointer, and writes activity history transactionally. The database records the actual timestamp. New relationships remain `unverified`, with no invented institutional effective date or verification identity. Existing verified relationships and their metadata are preserved as history rather than used to block the current assignment. Editable audit drafts still revalidate current scope and membership snapshots; historical submitted records are not rewritten.

## Deferred requirements

Every item below has status **Deferred — Pending Institutional Validation**:

| Requirement | Deferred implementation / preserved information |
| --- | --- |
| Institutional approval and verified relationship evidence | Current assignment is sufficient for operational coverage; prior verified records remain intact. No new approval mechanism is introduced. |
| Institutional source, effective/expiration dates and verification controls | Omitted from ordinary registry forms; deferred input fields are ignored by the API while the flag is off. Existing values remain stored. |
| Membership-change authorization impact review, justification and confirmation | The strict-mode review/token implementation remains behind the flag. Assignment changes do not invoke it in deferred mode. |
| Personnel designation documents, issuer authority, date validity and cross-cluster designation exceptions | Designation forms are omitted and new designation recording is disabled. Stored references/documents remain available through the existing permission-protected read APIs. Operational eligibility relies on role, assigned cluster/scope and auditor assignments. |
| Pilot availability and institutional unit-ownership eligibility | These metadata fields are preserved but do not gate structurally valid registered organizations in deferred mode. |

Archive dependency checks are **not** deferred: active child organizations and referenced accounts must be resolved before archival. There is still no destructive registry delete endpoint. Stable IDs, duplicate prevention, transactions, stale-write protection, audit logging and relationship history remain. Authentication, session controls, server-side roles, campus scope, auditor home-unit/conflict exclusions, document grants, confidentiality and file-integrity checks remain enforced. Audit-plan approval, evidence verification/publication and CAR closure are separate workflows and are unchanged by this registry setting.

## Affected components and integrations

- `OrganizationController`, `IqaClusterRegistry`, `OrganizationScope`, and `OrganizationImpact`: registry writes, effective operational membership, unit availability and archive dependencies.
- `IqaTeamEligibility`, `AuditPlanCoverage`, `AuditPlanPermissions`, `AuditPlanController`: current scoped campus discovery, preparation and team choices. `AuditPlanWorkflow` retains draft-snapshot checks and publication restrictions.
- `UserController`, `UserManagementPresenter`, `UserOrganization`, and `DesignationReferenceController`: account options, preserved metadata and deferred designation recording.
- `QmsArchiveAccess`, `QmsArchiveController`, `QmsAuditArchive`, `DocumentEditorAccess`, and `AtlWorkspace`: remove redundant institutional unit-verification gates using the same registry scope. Document ownership/classification checks remain separate and enforced.
- Organization Registry Blade/direct JS, shared membership partial, account-management Blade/JS and audit-plan Blade/JS: searchable selectors remain; institutional controls and routine verification warnings are omitted in deferred mode. Membership history remains in Organization Details.
- Native mobile continues to use the existing API directory/account contracts through `RoleScopeService` and registry-backed account options. No separate mobile institutional-governance screen or duplicated policy was found, so no Flutter UI change is needed. Physical-device acceptance is not claimed.

Strict-mode UI and server branches are retained for future reactivation, rather than removed as obsolete code. Existing migrations, verification records, references, supporting documents, account grants and historical plan snapshots are not deleted or mass-updated. No application-database migration is required for this deferral.

## Reactivation requirements

Before enabling enforcement, the institution must validate cluster/campus mappings, authoritative issuers, designation verification, effective/expiration rules, the pilot/ownership policy and consequential-change rules. Review memberships recorded during deferral, reconcile them without rewriting history, and establish an authorized verification procedure. Simply setting the flag to true does not verify these records and may remove operational coverage under the preserved strict rules.

Validate current and historical membership precedence, expired/missing evidence, account and auditor scope, stale drafts, archive dependencies, and cross-platform forms in a staging environment. Run both the strict-mode and deferred-mode regression suites before changing deployment configuration. Rebuild frontend assets and Laravel caches through the usual deployment process. Existing unconfirmed institutional verification mechanisms remain unimplemented; this feature flag does not certify them.

## Validation evidence

The focused results and artifacts for this change are recorded in `QMS-AUDIT-PROGRESS.md`. Backend tests use authenticated isolated `ct-v61@127.0.0.1:27018` and guarded random test databases. Browser checks use production Blade and compiled assets with intercepted synthetic HTTP; they are separate from backend persistence tests and do not constitute signed-in institutional UAT.

Focused validation completed: 88 PHP tests / 1,137 assertions, 19 JavaScript tests, the registry interaction script and all 45 responsive browser cases passed; six additional mobile plan checks also passed. The separate 25-case archive diagnostic suite recorded 15 failures, one error and one skip. Three sampled failures reproduced with enforcement enabled; no blanket clean archive-suite claim is made. See the checkpoint and retained reports for the exact limits.
