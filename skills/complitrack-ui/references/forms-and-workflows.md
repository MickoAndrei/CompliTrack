# Forms, Validation & Institutional Workflow Standards

## 1. Adaptive Form Layout Rules

- **Desktop (`>= 768px`)**: Use structured multi-column CSS grids (`grid-cols-1 md:grid-cols-2 gap-6`) for related short fields (e.g., `Document Code` + `Revision Number`, `Start Date` + `Target Date`, `Campus` + `College/Office`). Span full width (`md:col-span-2`) for long text areas (`Root Cause Analysis`, `Nonconformity Statement`).
- **Mobile (`< 768px`)**: Collapse all form grids cleanly into a single vertical column (`grid-cols-1 gap-4`).
- **Logical Field Grouping**: Divide long forms into numbered or titled `<section>` / `<fieldset>` blocks separated by `24px` vertical spacing and `1px` `--border-subtle` dividers.
- **Persistent Visible Labels**: Always render `<label>` above every input (`text-sm font-medium text-text-secondary`). Never rely on placeholder text as a label. Append `(Required)` or `(Optional)` explicitly so older users never guess field requirements.

---

## 2. Validation, Input Preservation & Submission Integrity

1. **Inline Field Validation**:
   - Validate on blur and on submit.
   - Display concise, actionable error text directly below the invalid field (`text-sm text-error flex items-center gap-1.5` with `alert-circle` icon), linked via `aria-describedby` and `aria-invalid="true"`.
   - Explain *how* to fix the error (e.g., `Target date must be on or after the CAR issuance date (Dec 01, 2026)` rather than `Invalid date`).
2. **Server-Side Validation Summary Banner**:
   - When server validation fails, scroll (respect reduced-motion preferences) to and focus a top-of-form `Error Alert Banner` listing all fields requiring correction, while preserving authorized non-secret input where safe; never retain credentials, restricted content or revoked drafts in client storage.
3. **Unsaved-Changes Warning**:
   - Track dirty form state (`isDirty`). Warn before navigating away or closing a modal/drawer (`Unsaved changes will be lost. Discard changes or continue editing?`).
4. **Authorized Draft Preservation**:
   - Multi-section authoring flows (`Audit Plan`, `Audit Checklist`, `IQA Report`, `CAR Part 2`) should provide an explicit `Save Draft` button and, where implemented and authorized, a confirmed autosave indicator (`Draft saved at Dec 01, 2026 · 10:42 AM`).
5. **No Premature Optimistic Success**:
   - **Never** mark an Audit Plan `Published`, a CAR `Officially Closed`, or an HR import `Committed` before the backend confirms persistence and audit-log recording. Show a loading state during submission, then display verified server confirmation.
6. **Exact Timestamp & Date Standard**:
   - Render all institutional timestamps as exact date + time (`Dec 01, 2026 · 02:30 PM` or `2026-12-01 14:30`) in `tabular-nums`, optionally followed by a muted relative hint (`(2 hours ago)`). Never use relative timestamps alone.

---

## 3. Canonical CompliTrack Workflow Lifecycles

Design each workflow using its exact V25 state sequence—never apply a generic status pipeline across modules:

### Workflow 1: HR Roster Provisioning & Rehire Reconciliation (`NAV-06`, `SCR-016`–`SCR-020`)
1. `Upload Roster` (`SCR-016`): Map the authorized stable personnel identifier, name fields, institutional email, applicable organizational affiliation and employment status; include position only if required by the approved roster schema.
2. `Dry-Run Validation Preview` (`SCR-017`): Mandatory two-step preview categorizing rows into `New`, `Updated`, `Unchanged`, `Missing`, and `Conflict` (e.g., returning employee matching existing `Person ID`).
3. `Reconcile & Commit`: Require stale-preview revalidation if underlying records changed; provision baseline scoped `Auditee` access only (`UM-01`), never auto-restoring prior elevated grants on rehire (`UM-225`–`228`).

### Workflow 2: Audit Plan Preparation, External QML Authorization & Publication (`NAV-12`, `SCR-043`–`SCR-053`)
1. `Draft` (`SCR-043`–`SCR-046`): Multi-step form configuring cluster cycle, pinned authorized reference versions, target units & DPMs, conflict-free eligible auditors (real-time COI & eligibility validation), and session schedule.
2. `Exported for QML` (`SCR-047`): Export formatted draft stamped `DRAFT — FOR EXTERNAL QML AUTHORIZATION` (`DES-09`).
3. `External Authorization Attached` (`SCR-048`): Upload QML-signed PDF and record external approving authority, reference number, and approval date (or record `Returned for Revision` with preserved version history `P-05`).
4. `Parity Verified` (`SCR-049`): Authorized ATL parity checklist (automated assistance only where implemented and validated) confirming uploaded signed document matches draft scope, units, DPMs, schedule, and revalidated auditor eligibility (`P-07`).
5. `Published (Locked)` (`SCR-050`–`SCR-051`): Explicit publication action activates scoped auditor workspaces once (`P-09`) and dispatches idempotent notifications (`NTF-02`–`03`). Post-publication edits require the `Controlled Plan Amendment Flow` (`SCR-052`, `P-13`).

### Workflow 3: Audit Execution, Closed-Door Caucus & Official Issuance (`NAV-13`, `NAV-14`, `NAV-19`, `NAV-20`)
1. `Assigned` -> `Preparing` -> `Ready [Advisory]` (`SCR-082`): Auditor reviews pinned references, Risk & Opportunity Registry (`ROR-07`), and logs advisory readiness (never blocks report submission `VAL-QA-06`).
2. `Fieldwork & Fact Validation` (`SCR-084`–`SCR-085`): Record checklist items using `C` (Compliant), `N` (Nonconformance), `O` (Observation), physical-original or digital evidence evaluations, and auditee verbal fact clarifications. On confirmed COI or suspension, immediately deny affected server-side viewing and editing where the grant no longer authorizes them; preserve records server-side and show a metadata-safe blocked state (`SCR-086`).
3. `Report Submitted` (`SCR-088`–`SCR-089`): Submit per-unit/DPM report and team-confidential draft `CAR Part 1` (strictly hidden from auditees).
4. `Closed-Door Caucus [Confidential]` (`SCR-059`–`SCR-061`): ATL and assigned auditors cross-check evidence, finalize consensus wording/classification, return unclear reports with preserved original submissions (`UM-156`), or route retrospective COI cases to an independent reviewer (`UM-177`–`181`).
5. `Closing Meeting Acknowledged` (`SCR-062`): Record Process Owner receipt acknowledgment (distinct from agreement or official issuance).
6. `Officially Released (Locked)` (`SCR-063`): Attach externally signed QML/QA report & CARs, log official issuance in CAR Log (`Report deliberation: REV-17`, `CAR Log mapping: LOG-01–14`), lock canonical files, and publish to Process Owners.

### Workflow 4: Corrective Action Request (CAR) Closure (`NAV-15`, `NAV-21`, `NAV-24`, `NAV-27`)
1. `Issued / Open` -> `Acknowledged` (`SCR-108`): Designated Process Owner acknowledges CAR and authors `Part 2` (root cause, correction, corrective action plan, target dates).
2. `Delegated Tasks Active` (`SCR-109`, `SCR-099`–`100`): Process Owner delegates action items to unit staff; staff submit completion evidence.
3. `Submitted for Verification` (`SCR-110`): Process Owner consolidates evidence and requests verification.
4. `Under Verification` (`SCR-066`, `SCR-092`–`093`): ATL assigns an independent conflict-free Verifying Auditor (`CLO-02`, blocking self-verification). Verifier records `Further Action Required` (returns to Process Owner) or `Closure Recommended` (forwards to ATL).
5. `ATL Endorsed (Pending QA)` (`SCR-067`): ATL records concurrence and exports completed CAR packet externally to QA/QML.
6. `Officially Closed` (`SCR-068`): Recorded **only** after attaching externally signed QA/QML closure evidence and entering the official closure date (`CLO-10`–`15`).

### Workflow 5: Controlled Document Stewardship (`NAV-28`, `NAV-29`)
- Process Owners maintain working DPM revisions and the unit `Risk & Opportunity Registry` (`ONLYOFFICE`, `SCR-113`) and log external QA submission (`SCR-114`).
- Document Controllers register externally approved copies (`SCR-116`) without altering signed originals (`UM-119`), enforce single active revision per code (`Current Effective` vs. `Pending Effectivity` vs. `Superseded` vs. `Withdrawn`), and honor active legal holds (`SCR-118`).
