# V25 Requirements Traceability & Canonical Terminology

All CompliTrack UI design and implementation work traces directly to **`CompliTrack-Core-Role-Functions-V25.xlsx`** (or its latest verified successor).

---

## 1. V25 Baseline Metrics & Governance Posture

| Metric ID | Baseline Indicator | Count / Status | Governance Rule |
|---|---|---|---|
| `BASE-02` | Original specification entries | `526` | Tracked separately from V25 UI mapping rows |
| `BASE-03` | `Keep` (agreed working design) | `445` (`84.6%`) | Baseline working rules for UI design |
| `BASE-04` | `Confirm with QMS` (institutional validation pending) | `81` (`15.4%`) | Mapped across `25 VAL-*` groups; apply provisional labels & conservative default-deny |
| `BASE-05` / `06` | `Discuss` & `Revise` internal entries | `0` open | All `15 DES-*` and `2 REV-*` groups resolved in V24/V25 |
| `BASE-08` | Navigation modules mapped (`NAV-01`–`NAV-33`) | `33 / 33` | Covers `20 / 20` Core Functions across Web Desktop, Web Mobile, and Native Mobile |
| `BASE-09` | Individual UI screens inventoried (`SCR-001`–`SCR-130`) | `130` frames | Baseline logical UI screen inventory for Figma & frontend implementation |

**Critical Honesty Rule**: Do not treat V25 working design mapping as evidence that a feature is implemented in code or institutionally ratified by USTP. Distinguish agreed functional requirements from `VAL-*` (institutional validation), `VER-*` (technical verification), and actual implementation.

---

## 2. Canonical UI Terminology Standard (`TERM-01`–`TERM-14`)

Use these exact labels in all Figma mockups, Blade views, Flutter widgets, and user-facing copy:

| Term ID | Concept | Canonical UI Label | Mandatory Usage & Distinction | Prohibited Variants |
|---|---|---|---|---|
| `TERM-01` | ICT administrator | **Super Admin** | Technical admin workspace only (`NAV-05`–`10`); zero audit/document-control authority | `System Owner`, `Audit Admin`, `QA Admin` |
| `TERM-02` | Audit Team Leader | **ATL** | Cluster-scoped audit planning, monitoring, caucus review, external QML routing (`NAV-11`–`17`) | `QML`, `Lead Approver`, `Global Admin` |
| `TERM-03` | Qualified assigned auditor | **Auditor** | Scoped to published assignments or independent CAR verifications (`NAV-19`–`21`) | `Inspector`, generic `Reviewer` |
| `TERM-04` | Regular audited personnel | **Auditee** | Default baseline responsibility for provisioned regular personnel (`NAV-18`, `NAV-22`–`25`) | `Staff User`, `Employee Role` |
| `TERM-05` | Accountable process representative | **Process Owner** | Conditional responsibility on existing account (`NAV-26`–`28`); pending `VAL-PO-01` | `Department Admin`, `Unit Approver` |
| `TERM-06` | Authorized document custodian | **Document Controller** | Conditional responsibility on existing account (`NAV-29`); not a 5th primary role (`VAL-DC-01`) | `Fifth Primary Role`, `DMS Admin` |
| `TERM-07` | Corrective Action Request | **CAR** | Use `CAR Part 1` (NC statement), `CAR Part 2` (Root Cause & Plan), `Verification`, `Official Closure` | `NCR` (except citing external form title pending `VAL-QA-06`) |
| `TERM-08` | Department procedure reference | **DPM** | Retain acronym `DPM` consistently until USTP official expansion is confirmed (`VAL-DC-03`) | Unverified expanded titles |
| `TERM-09` | Checklist compliance result | **Compliant (C)** | Audit execution checklist code only (`EXE-08`) | `Passed`, `Approved` |
| `TERM-10` | Checklist nonconformance result | **Nonconformance (N)** | Audit execution checklist code only (`EXE-08`); keep `N` distinct from formal `NC` | `NC` inside checklist codes |
| `TERM-11` | Checklist observation result | **Observation (O)** | Audit execution checklist code only (`EXE-08`); do not equate with `OFI` until `VAL-QA-06` | `OFI` as automatic synonym |
| `TERM-12` | Formal nonconformity finding | **Nonconformity (NC)** | Formal finding classification finalized in caucus/report (`REV-05`, `EXE-09`) | Checklist `N` |
| `TERM-13` | CAR final status | **Officially Closed** | Applied **only** after externally signed QA/QML closure evidence & date are recorded (`CLO-11`–`12`) | `Closed` on verifier pass or ATL endorsement |
| `TERM-14` | Organizational scope | **Cluster / Campus / College / Department / Office / QMS Process** | Data-driven from Organizational Structure (`SA-02`) | Hardcoded `CET` or illustrative campus names |

---

## 3. Master Navigation & Screen Traceability (`NAV-01`–`NAV-33`)

| NAV ID | Workspace | Module Name | Core Functions | Screen IDs | Key VAL / VER Dependencies |
|---|---|---|---|---|---|
| `NAV-01` | Shared | Authentication | `SA-01`, `SA-03` | `SCR-001`–`005` | `VAL-ICT-02`, `VAL-HR-01` / `VER-01`, `VER-02` |
| `NAV-02` | Shared | Notifications | `ATL-02/05/06`, `AU-01`, `AE-01` | `SCR-006`–`008` | `VAL-ICT-02`, `VAL-QA-08` / `VER-02`, `VER-07` |
| `NAV-03` | Shared | Help & Support | `SA-03`, `ATL-02`, `AU-01`, `AE-01` | `SCR-009`–`010` | `VER-08` |
| `NAV-04` | Shared | My Account | `SA-01`, `AU-01`, `AE-01` | `SCR-011`–`012` | `VAL-HR-01` / `VER-01`, `VER-02` |
| `NAV-05` | Super Admin | Dashboard | `SA-03`, `SA-04` | `SCR-013`–`014` | `VAL-ICT-01` / `VER-06` |
| `NAV-06` | Super Admin | User Management | `SA-01` | `SCR-015`–`020` | `VAL-HR-01`, `VAL-HR-02`, `VAL-ICT-01` / `VER-01`, `02`, `04` |
| `NAV-07` | Super Admin | Organizational Structure | `SA-02` | `SCR-021`–`024` | `VAL-QA-01`, `VAL-PO-01` / `VER-01`, `VER-04` |
| `NAV-08` | Super Admin | Access Management | `SA-01` | `SCR-025`–`030` | `VAL-ICT-01`, `VAL-QA-01/02/10`, `VAL-PO-01`, `VAL-DC-01` / `VER-01`, `02` |
| `NAV-09` | Super Admin | System Activity Logs | `SA-03`, `SA-04` | `SCR-031`–`033` | `VAL-RET-04` / `VER-01`, `VER-05`, `VER-08` |
| `NAV-10` | Super Admin | System Settings | `SA-03` | `SCR-034`–`038` | `VAL-RET-01`–`07`, `VAL-ICT-01` / `VER-04`, `05`, `06` |
| `NAV-11` | ATL | Dashboard | `ATL-03` | `SCR-039`–`041` | `VAL-QA-01`, `VAL-QA-05` / `VER-01`, `VER-08` |
| `NAV-12` | ATL | Audit Plans | `ATL-01`, `ATL-02`, `ATL-03` | `SCR-042`–`053` | `VAL-QA-01`–`04`, `VAL-DC-02` / `VER-01`, `03`, `07` |
| `NAV-13` | ATL | Audit Monitoring | `ATL-03` | `SCR-054`–`057` | `VAL-QA-05`, `VAL-HR-02` / `VER-01`, `VER-07` |
| `NAV-14` | ATL | Audit Report Review | `ATL-04`, `ATL-05` | `SCR-058`–`063` | `VAL-QA-01/04/06/07` / `VER-01`, `03`, `05` |
| `NAV-15` | ATL | CAR Management | `ATL-06` | `SCR-064`–`069` | `VAL-QA-07`, `VAL-QA-08`, `VAL-RET-02` / `VER-01`, `05`, `07` |
| `NAV-16` | ATL | Reports & Analytics | `ATL-03`, `ATL-06` | `SCR-070`–`073` | `VAL-QA-06`, `VAL-QA-09` / `VER-01`, `VER-08` |
| `NAV-17` | ATL | QMS Documents | `ATL-01`, `ATL-02`, `ATL-05` | `SCR-074`–`077` | `VAL-DC-02`, `VAL-DC-03`, `VAL-RET-07` / `VER-03`, `VER-05` |
| `NAV-18` | Personnel | Dashboard | `AU-01`, `AE-01` | `SCR-078`–`080` | `VAL-HR-02`, `VAL-RET-07` / `VER-01`, `VER-08` |
| `NAV-19` | Personnel | Assigned Audits | `AU-01`, `AU-02`, `AU-03` | `SCR-081`–`086` | `VAL-QA-02/04/05/06`, `VAL-DC-03` / `VER-01`, `02`, `03` |
| `NAV-20` | Personnel | My Audit Reports | `AU-04`, `AU-05` | `SCR-087`–`090` | `VAL-QA-06` / `VER-01`, `03`, `05` |
| `NAV-21` | Personnel | CAR Verification | `AU-06` | `SCR-091`–`093` | `VAL-QA-07` / `VER-01`, `VER-05` |
| `NAV-22` | Personnel | My Audit Schedule | `AE-01` | `SCR-094`–`095` | `VAL-QA-05` / `VER-01`, `VER-08` |
| `NAV-23` | Personnel | Evidence Requests | `AE-02` | `SCR-096`–`098` | `VAL-DC-03` / `VER-01`, `VER-03` |
| `NAV-24` | Personnel | My Corrective Actions | `AE-03`, `AE-04` | `SCR-099`–`101` | `VAL-QA-08` / `VER-01`, `VER-08` |
| `NAV-25` | Personnel | QMS Documents | `AU-02`, `AE-01`, `AE-02` | `SCR-102`–`104` | `VAL-DC-02`, `VAL-DC-03`, `VAL-RET-07` / `VER-01`, `03` |
| `NAV-26` | Process Owner | Unit Findings | `AE-01` | `SCR-105`–`106` | `VAL-PO-01`, `VAL-QA-06` / `VER-01`, `VER-08` |
| `NAV-27` | Process Owner | CAR Management | `AE-03`, `AE-04` | `SCR-107`–`111` | `VAL-PO-01`, `VAL-QA-07`, `VAL-QA-08` / `VER-01`, `05`, `07` |
| `NAV-28` | Process Owner | Organizational Documents | `AE-02` | `SCR-112`–`114` | `VAL-PO-01`, `VAL-DC-02` / `VER-01`, `03`, `05` |
| `NAV-29` | Doc Controller | Controlled Document Stewardship | `SA-02`, `ATL-01`, `AE-02` | `SCR-115`–`119` | `VAL-DC-01`–`03`, `VAL-RET-05`–`07` / `VER-01`, `03`, `05` |
| `NAV-30` | Native Mobile | Home | `ATL-03`, `AU-01`, `AE-01` | `SCR-120`–`121` | `VAL-QA-05` / `VER-01`, `02`, `08` |
| `NAV-31` | Native Mobile | Tasks | `AU-02/03/06`, `AE-03/04`, `ATL-03` | `SCR-122`–`125` | `VAL-QA-06`, `VAL-QA-07` / `VER-01`, `02`, `08` |
| `NAV-32` | Native Mobile | Documents | `AU-02`, `AE-02` | `SCR-126`–`128` | `VAL-DC-03` / `VER-02`, `03`, `08` |
| `NAV-33` | Native Mobile | More | `SA-03`, `AU-01`, `AE-01` | `SCR-129`–`130` | `VAL-ICT-02` / `VER-02`, `08` |

---

## 4. Cross-Worksheet Reference Disambiguation (`SC-07`)

Always qualify overlapping requirement IDs with their source worksheet name:
- `Activity logs: LOG-01–15` vs. `CAR Log mapping: LOG-01–14`
- `Report deliberation: REV-01–17` (incl. `REV-17` CAR Log issuance) vs. `Validation and verification: REV-01–02`
- `Audit execution: EXE-13` (Auditor report compilation/submission) vs. `Audit execution: EXE-15` (Closing Meeting presentation)

## 5. Refresh and coverage policy

V25 figures and IDs are a historical snapshot. When a verified successor exists, use its source rows and update references; never infer Figma coverage from the inventory. Record coverage separately for desktop web, mobile web and native mobile; not all web screens apply to Flutter. Disambiguate overlapping IDs in annotations. If a copied requirement or SCR reference conflicts with the actual workbook, the verified workbook wins; flag the discrepancy before changing mockups.

## 6. Audit mapping rules

A logical inventory row may map to multiple frame nodes or reusable component states. Record desktop web and mobile web evidence separately, and native only where applicable. Preserve SCR/NAV IDs; new uncovered requirements or missing native authentication inventory rows are proposed additions pending reconciliation, not automatically approved new identifiers. Use the exact workbook source and sheet-qualified requirement references, not copied examples when they differ. Record the workbook filename/version, Figma file/page/frame link and inspection method in the audit report. Do not edit source requirement decisions or institutional/technical tracker statuses merely because a mockup exists.
