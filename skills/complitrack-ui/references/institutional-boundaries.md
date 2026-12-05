# CompliTrack Institutional & Authorization Boundaries

The UI must strictly enforce USTP's institutional separation of duties, confidentiality rules, external approval gates, and conservative default-deny policies.

---

## 1. Identity & Authorization Invariants

1. **One Account Per Person (`UM-01`)**: Every authorized user has one institutional `Person ID`. Never create separate login accounts for Auditor vs. Auditee or Process Owner roles.
2. **Presentation Role Switchers Grant Zero Permissions (`AUDD-03`, `VER-01`)**: Role filters (`All Tasks`, `Auditor`, `Auditee`) only filter UI display. Every route, API call, Socket.IO room, and ONLYOFFICE session is enforced server-side against verified active grants.
3. **No Invented Primary Login Workspaces**: Support only `Super Admin`, `ATL`, `Auditor`, and `Auditee`, plus conditional `Process Owner` (`NAV-26`–`28`) and `Document Controller` (`NAV-29`) views on an existing account. Never invent HRMO, QML, Chancellor, or Auditor-in-Training primary login workspaces.
4. **Super Admin (ICT) Isolation (`SA-01`–`04`)**:
   - ICT manages accounts, organizational structure, designations, technical health, and System-domain logs (`LOG-01`).
   - ICT **cannot** view confidential audit findings, caucus deliberations, CAR evidence, or controlled document contents by default, and **cannot** approve audit scopes, plans, or documents.
5. **External QML / QA Authorization (`ATL-02`, `ATL-05`, `ATL-06`)**:
   - QML and QA Office authorizations occur externally via signed institutional documents.
   - CompliTrack provides **no** in-app "Approve as QML" button. Instead, the UI captures the external signed PDF, approving authority name, document reference number, approval date, and parity verification before explicit publication or closure recording.
6. **Conflict of Interest (COI) & Impartiality (`UM-121`–`146`, `UM-186`)**:
   - Auditors are blocked from auditing their home unit or viewing auditor-side working files for their home unit (`QMS-16`).
   - Verifying Auditors cannot verify CARs where they have a conflict or self-involvement (`CLO-02`).
   - Confirmed conflicts revoke the affected grant/assignment and block unauthorized viewing and editing; retrospective flags follow independent reviewer assessment and controlled correction, not automatic invalidation of prior submissions.
7. **Confidentiality of Drafts & Caucus (`REV-02`, `EXE-14`)**:
   - Draft audit reports, draft `CAR Part 1` items, and closed-door caucus deliberations are strictly invisible to Auditees and Process Owners until officially issued after external QML/QA authorization.
8. **Three-Stage CAR Closure Separation (`CLO-01`–`15`)**:
   - `Verifier Pass / Closure Recommended` != `Officially Closed`.
   - `ATL Concurrence / Endorsement` != `Officially Closed`.
   - `Officially Closed` is applied **only** when externally signed QA/QML closure evidence and official closure date are recorded (`SCR-068`).

---

## 2. Feature Flags, Deferred Capabilities & Disabled Controls

| Capability | UI & System Rule | Reference |
|---|---|---|
| **Management Review** | Provide scoped working exports (`UNOFFICIAL WORKING COPY`) in ATL Reports & Analytics (`SCR-073`). Do **not** build a dedicated Management Review executive dashboard. | `DES-15`, `RPT-14`, `VAL-QA-09` |
| **Google Workspace SSO** | Optional adapter (`SCR-001`, `SCR-004`), **disabled/hidden by default** until institutional issuer/subject linking is approved. Never auto-merge accounts by email alone. | `DES-13`, `UM-50`, `VAL-ICT-02` |
| **Redis Cache** | Optional performance cache (`SCR-034`), **disabled by default**. MongoDB remains the sole authoritative store; UI shows `Not configured` when disabled. | `DES-15`, `UM-218` |
| **Automated HR Sync** | **Deferred** pending HRMO authorization (`UM-52`). Use manual two-step staged roster import (`SCR-016`–`017`). | `DES-13`, `VAL-HR-01` |
| **Auditor-in-Training** | Conditional eligibility flag (`SCR-027`) and supervised badge (`SCR-082`), **disabled by default** until `VAL-QA-02` is confirmed. Trainees cannot submit independent reports or verifications. | `DES-12`, `UM-40` |
| **Production DB Wipe / Reset** | **Strictly prohibited** in the normal application UI (`SA-03`, `SCR-037`). Dev-only reset utilities must be isolated and inaccessible in production. | `DES-01`, `VER-05` |
| **Automatic Records Disposal** | **Disabled by default** (`SCR-037`). Retention periods are configurable policy fields (`VAL-RET-01`–`07`); permanent disposal requires written NAP/RMO authority and active legal-hold clearance. | `VAL-RET-06`, `UM-204` |
| **Restricted Document Scans** | Support separate Auditee presentation/availability and authorized Auditor/verifier physical-original verification records (`SCR-085`, `SCR-097`, `SCR-128`). Never force users to photograph or upload restricted or wet-signed originals. | `EXE-05`, `QMS-19`, `VAL-DC-03` |

---

## 3. Canonical UI Workflow & System State Matrix (19 Required States)

Apply state labels specific to each module's lifecycle—never apply one generic status list everywhere:

| UI State | Applicable Modules | Badge Token | Required Visual & Behavioral Treatment |
|---|---|---|---|
| `Draft` | Audit Plans, Reports, CAR Part 2, Working DPMs | `--surface-secondary` + `--text-secondary` (`edit-3`) | Editable only by authorized contributors/owners; audit drafts/caucus content invisible to auditees; CAR Part 2 drafts visible only to authorized process-side participants |
| `Pending external authorization` | Audit Plans (`SCR-048`), IQA Reports (`SCR-063`), DPM Revisions (`SCR-114`) | `--warning-subtle` + `--warning` (`clock`) | Waiting for external QML/QA signature; publication locked |
| `Authorization recorded` | Audit Plans (`SCR-048`), Document Register (`SCR-116`) | `--info-subtle` + `--info` (`file-check`) | Signed file & reference metadata attached; ready for parity check/publication |
| `Published` | Audit Plans (`SCR-051`), Issued Findings/CARs (`SCR-063`) | `--success-subtle` + `--success` (`check-circle-2`) | Canonical record locked; scoped workspaces & notifications active |
| `Returned for revision` | Audit Plans (`P-05`), Audit Reports (`SCR-060`) | `--warning-subtle` + `--warning` (`rotate-ccw`) | Displays reviewer notes; preserves original submission snapshot |
| `Superseded` | Audit Plans (`SCR-053`), QMS Documents (`SCR-077`, `SCR-118`) | `--surface-secondary` + `--text-muted` (`archive`) | Prominent top banner warning against using outdated criteria |
| `Withdrawn` | QMS Documents (`SCR-115`, `SCR-118`) | `--error-subtle` + `--error` (`ban`) | Removed from active selection; preserved in historical audit trail |
| `Assigned` | Auditor Assignments (`SCR-081`), Corrective Tasks (`SCR-099`) | `--info-subtle` + `--info` (`user-check`) | Scoped task active; displays exact unit, DPM, and due date |
| `Preparing` | Auditor Preparation (`SCR-082`) | `--info-subtle` + `--info` (`clipboard-edit`) | Individual advisory preparation state (`AP-10`) |
| `Ready [Advisory]` | Auditor Preparation (`SCR-082`) | `--success-subtle` + `--success` (`check`) | Labeled `Ready (Advisory)` so it is never mistaken for formal plan sign-off |
| `Blocked` | ATL Readiness (`SCR-039`), Assignments (`SCR-056`, `SCR-086`) | `--error-subtle` + `--error` (`octagon-alert`) | Explains permitted blocker metadata and denies unauthorized reads and writes |
| `Overdue` | CARs (`SCR-064`), Corrective Tasks (`SCR-099`), Access Reviews (`SCR-029`) | `--error-subtle` + `--error` (`alert-triangle`) | Escalated priority; preserves original target date unless formally extended |
| `Verification pending` | CAR Management (`SCR-065`, `SCR-110`), CAR Verification (`SCR-091`) | `--info-subtle` + `--info` (`search-check`) | Awaiting independent verifier assessment |
| `Further action required` | CAR Management (`SCR-065`, `SCR-110`), CAR Verification (`SCR-093`) | `--warning-subtle` + `--warning` (`corner-up-left`) | Returned by independent verifier with rationale; Process Owner action required |
| `Officially closed` | CAR Management (`SCR-068`, `SCR-111`) | `--success-subtle` + `--success` (`lock`) | Immutable final state after external QA/QML closure record & date are logged |
| `Access denied (403)` | All modules (`SCR-005`, `SCR-086`, `SCR-104`) | `--error-subtle` + `--error` (`shield-off`) | Default-deny screen explaining scope boundary without leaking record data |
| `Service unavailable / Not monitored` | Super Admin Dashboard (`SCR-013`), System Settings (`SCR-034`) | `--surface-secondary` / `--warning-subtle` (`help-circle`) | Honest telemetry fallback (`Not monitored` / `Not configured`); never fabricated |
| `Offline draft` | Native Mobile (`SCR-123`, `SCR-127`) | `--warning-subtle` + `--warning` (`hard-drive`) | Stored in encrypted app-private storage only; clearly badged unsynced |
| `Synchronization pending` | Native Mobile (`SCR-120`, `SCR-123`) | `--info-subtle` + `--info` (`refresh-cw`) | Queued for upload upon network reconnect & session reauthorization |

## 4. Non-negotiable access and recovery refinements

- Account/session revocation denies all affected sessions; grant or assignment revocation denies only the affected scope and retains unrelated legitimate responsibilities. No read-only fallback for lost confidential access. Preserve prior records server-side; historical authorship is not a retrieval right.
- A disconnected device cannot receive immediate revocation. Permit only authorized encrypted temporary drafts; no persistent restricted references, no unconditional offline capture or sync. Purge affected local data upon receipt/reauthorization failure and clear app-private protected data on sign-out; no promise of forensic erasure.
- Database switchover and break-glass execution use authorized external ICT procedures, not ordinary UI switches; UI is read-only status/guidance. No production reset route. No automatic disposal.
- Periodic review overdue is distinct from expiry, explicit revocation or confirmed conflict. Flag and escalate without automatic suspension unless an approved policy authorizes it; never silently extend an expired grant.
- External authorization format, signatory and distribution remain subject to institutional confirmation. A signed file attachment is not itself proof of authority or publication. Keep exact canonical originals unaltered.
- Distinguish service unavailable, unknown, not monitored and not configured; do not infer health from missing telemetry. Management Review exports only authorized released records; other authorized draft working analytics are separate.

## 5. Sensitive document and offline boundaries

Read-only is not an entitlement: verify access to the exact record/revision first. Preserve pinned criteria identifiers when access is withdrawn; never silently replace criteria. UI controls cannot guarantee screenshot prevention or erase exported copies. Disconnected devices cannot receive instantaneous revocation. Temporary encrypted drafts are permitted only for approved tasks/data categories; no restricted QMS originals or confidential records offline by default. Revalidate before access/upload on reconnect; purge affected cached data when revocation is learned, preserving unrelated authorized work. Legal holds prevent disposal, not automatically all permitted viewing or edits. Follow approved retention and correction procedures.
