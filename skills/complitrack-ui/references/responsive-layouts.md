# Responsive Architecture & Screen Pattern Blueprints

CompliTrack targets **three distinct platforms**—never treat Web Mobile or Native Mobile as a shrunken desktop viewport.

---

## 1. Platform Breakpoints & Structural Shells

| Platform | Viewport Baseline | Navigation Shell | Content Width Governance |
|---|---|---|---|
| **Web Desktop** | `>= 1024px` (`1440×900` Figma baseline) | Persistent collapsible left sidebar (`256px` / `68px`) + sticky `64px` top utility bar | Fluid `max-w-7xl` (`1280px`) or full-width for tables/matrices; `max-w-4xl` (`896px`) for forms; `70ch` for reading panes |
| **Web Mobile** | `320px–767px` (`390×844` Figma baseline) | Sticky `56px` top bar with hamburger trigger -> slide-over navigation drawer + breadcrumbs | Full-width single-column stack (`px-4`), responsive table cards or sticky-first-column horizontal scroll |
| **Native Mobile (Flutter)** | `360px–430px` portrait (`390×844` Figma baseline) | Bottom `NavigationBar` with 4 fixed task tabs: `Home` (`NAV-30`), `Tasks` (`NAV-31`), `Documents` (`NAV-32`), `More` (`NAV-33`) | `SafeArea`-bounded scrollable task lists, bottom sheets, and full-screen fieldwork/capture views (`DES-10`) |

---

## 2. Blueprints for All 17 Application Screen Archetypes

### 1. Authentication & Pre-Auth Screens (`NAV-01`, `SCR-001`–`SCR-005`)
- **Layout**: Centered single card (`max-w-md`, `p-8`) on `--bg` with USTP / CompliTrack institutional header, plain-language sign-in form, and optional feature-flagged `Sign in with USTP Google Workspace` button (hidden when disabled per `UM-50`).
- **States**: Explicit distinction between `401 Session Expired` (prompts clean re-authentication preserving return path) and `403 Access Denied` (explains insufficient responsibility/scope with `Return to Authorized Workspace` button, leaking zero restricted record details). No public self-registration link.

### 2. Administrative Dashboards (`NAV-05`, `SCR-013`)
- **Layout**: Top page header -> 3-column Account Status KPI strip -> 2-column Service Health + Backup/Restoration Drill grid -> Actionable Technical Exceptions table -> Recent System Activity list.
- **Mobile Adaptation**: KPIs stack vertically; Service Health cards collapse to a 1-column status list.

### 3. Operational & Dual-Role Dashboards (`NAV-11`, `NAV-18`, `SCR-039`, `SCR-078`)
- **ATL Layout**: Cycle selector header -> Full-width Deployment Readiness Strip -> 2-column split (`Blockers & Exceptions` left `60%`, `ATL Decision Queue` right `40%`) -> Quick Links bar.
- **Personnel Layout**: Acting banner (when active) -> 2-column `Auditor` vs. `Auditee / Process Owner` summary panels -> Role filter bar -> Deadline-prioritized Action Queue table -> 7-day Schedule strip.

### 4. Data Tables & Searchable Registries (`NAV-06`, `NAV-08`, `NAV-15`, `NAV-17`, `NAV-25`, `NAV-27`, `NAV-29`)
- **Desktop Layout**: Full-width container with integrated search/filter toolbar, sticky column headers, `tabular-nums` IDs/dates, visible primary row action + overflow menu, and pagination footer.
- **Web Mobile Adaptation**: Transform multi-column rows into structured summary cards displaying primary ID, title, status badge, due date, and full-width `Open` button (or preserve horizontal scroll with sticky first column for numerical logs).

### 5. Audit Planning (`NAV-12`, `SCR-042`–`SCR-053`)
- **Layout**: Top horizontal Stepper (`1. Metadata` -> `2. Units & DPMs` -> `3. Auditors & COI` -> `4. Schedule` -> `5. Review & Export`) + active step form body + persistent step navigation footer (`Back`, `Save Draft`, `Save & Continue`). External QML authorization attachment (`SCR-048`) and parity verification (`SCR-049`) sit in dedicated sequential panels before publication.

### 6. Audit Assignment Workspaces (`NAV-19`, `SCR-081`–`SCR-086`)
- **Layout**: Persistent assignment header banner (Unit, DPM code & pinned revision, schedule, advisory readiness selector, `Team-Confidential` badge) + horizontal sub-navigation tabs (`Overview & Logistics`, `Pinned References & Risk Registry`, `Checklist & Field Notes`, `Evidence & Fact Validation`) + contextual drawer for quick reference inspection without leaving notes.

### 7. Checklist Builders & Execution (`SCR-084`, `SCR-123`)
- **Layout**: Grouped clause/DPM criterion rows with clear `C` (Compliant), `N` (Nonconformance), and `O` (Observation) radio controls, structured field-note textarea, evidence link/physical-verification selector, and explicit `Save Draft` / autosave status.

### 8. Evidence Submission & Physical-Original Verification (`NAV-23`, `SCR-085`, `SCR-096`–`SCR-098`, `SCR-127`–`SCR-128`)
- **Layout**: Request summary header (requested criterion, deadline, requesting auditor) + dual-mode response card offering either **Digital File Upload / Mobile Camera Scan** or **`Physical original available/presented` response for Auditees, with a separate `Physical Original Verified On Site` action for authorized Auditors/verifiers**, followed by submission history and auditor clarification thread.

### 9. Report Deliberation / Closed-Door Caucus (`NAV-14`, `SCR-058`–`SCR-063`)
- **Layout**: High-visibility `Team-Confidential — Closed-Door Caucus` header -> Split-pane comparison view (`Original Auditor Submission [Read-Only]` on left `45%` vs. `Consensus Report & Draft CAR Part 1` on right `55%`), retrospective COI routing trigger (`SCR-061`), closing meeting acknowledgment recorder (`SCR-062`), and external QML/QA release panel (`SCR-063`).

### 10. Corrective Action Monitoring (`NAV-15`, `NAV-21`, `NAV-24`, `NAV-27`)
- **Layout**: CAR header strip (CAR No., Unit, Clause/DPM, Target Date, Lifecycle Badge) -> Tabbed or sequential sections (`Part 1: Nonconformity [Locked]`, `Part 2: Root Cause & Action Plan`, `Delegated Tasks`, `Verification & ATL Concurrence`, `Official QA Closure`) + chronological Status Timeline sidebar/panel.

### 11. Document Management & Viewers (`NAV-17`, `NAV-25`, `NAV-28`, `NAV-29`, `SCR-075`, `SCR-103`, `SCR-113`)
- **Management Layout**: Hierarchical breadcrumb (`Cycle > Campus > Unit`) + structured register table showing canonical version badges (`Current Effective`, `Pending Effectivity`, `Superseded`, `Withdrawn`).
- **Viewer Layout**: Minimal top control bar (`Back`, Document Code & Revision badge, `Read-Only Controlled View` or `Authorized Working Copy` badge, policy-governed download button) + full-height embedded **ONLYOFFICE** frame (`calc(100vh - 112px)`).

### 12. Reports & Analytics (`NAV-16`, `SCR-070`–`SCR-073`)
- **Layout**: Cycle & cluster filter header -> Scope notice (explicit scope/class selector: authorized draft working analytics versus officially released findings; Management Review uses released records only) -> 2-column accessible chart grid (Coverage, Recurrence, CAR Aging) with `View data table` toggles -> `Export Unofficial Working Copy / Management Review Input` modal trigger.

### 13. User & Access Management (`NAV-06`, `NAV-08`, `SCR-015`–`SCR-030`)
- **Layout**: Personnel directory table + two-step HR roster import (`Upload` -> `Dry-Run Reconciliation Preview`) and time-bound responsibility grant manager (`ATL`, `Auditor`, `Process Owner`, `Document Controller`) with real-time COI & eligibility guardrails.

### 14. Activity Logs (`NAV-09`, `SCR-031`–`SCR-033`)
- **Layout**: Immutable chronological event table (`Domain: System only (ICT technical activity)`, `Timestamp`, `Actor & Capacity`, `Action`, `Target`, `Correlation ID`) + right-hand `Permitted Technical Metadata Drawer` (`SCR-032`).

### 15. System Settings (`NAV-10`, `SCR-034`–`SCR-038`)
- **Layout**: Left vertical sub-navigation (`Services & Redis`, `Backups & Drills`, `Database Status`, `Retention & Legal Holds`, `Recovery Guidance (read-only)`) + right configuration panel (`max-w-3xl`) with explicit safety banners (`Production wipe routes absent/inaccessible`, `Auto-disposal disabled`).

### 16. Notifications (`NAV-02`, `SCR-006`–`SCR-008`)
- **Layout**: Top bar popover (`SCR-007`) for quick triage + full `Notifications Center` (`SCR-006`) with tabs (`All`, `Unread`, `Action Required`), role-context filter (`Auditor` vs. `Auditee`), and `Mark as read` action explicitly decoupled from underlying task completion.

### 17. Account Profiles & Boundary Screens (`NAV-04`, `SCR-011`–`SCR-012`, `SCR-005`, `SCR-086`)
- **Profile Layout**: `max-w-3xl` view separating read-only HR identity (`Person ID`, campus, unit, position) from active scoped responsibilities and security/theme controls.
- **Permission-Denied / COI Freeze Layout**: Calm `--error-subtle` / `--surface` panel explaining the boundary (`403` or `Assignment Frozen`) with safe return navigation.

---

## 3. Native Mobile (Flutter) Feature Boundary (`NAV-30`–`NAV-33`, `DES-10`)

- **4 Bottom Navigation Destinations**:
  1. `Home` (`NAV-30`): Role-labeled urgent tasks, next 7-day schedule, compact ATL readiness summary (ATL only).
  2. `Tasks` (`NAV-31`): Fieldwork checklists/notes, assigned CAR verification form, auditee/owner corrective responses, ATL read-only monitoring.
  3. `Documents` (`NAV-32`): Task-bound documents, camera edge-detection scan/crop & upload, role-scoped physical-original presentation or authorized verification, read-only controlled references.
  4. `More` (`NAV-33`): Notifications inbox, account/security info, help, `Open Full Web Workspace` handoff link, and `Sign Out & Clear Local Cache`.
- **Web-Only Exclusions**: Do **not** build Audit Plan publication, Closed-Door Caucus consolidation, Official CAR Closure recording, or Super Admin User/System Settings in Flutter. Direct users to the Web Workspace via `More`.
- **Offline & Security Behavior**: Online-first; allow encrypted app-private temporary drafts only when authorized; never cache restricted documents persistently offline; require session re-validation on reconnect and purge app-private affected data on sign-out or upon learning of revocation; disconnected devices cannot receive immediate revocation. Revalidate on reconnect before access or sync; preserve unaffected responsibilities (`UM-220`).

## 4. Intermediate widths and reflow

At 768–1023px use a collapsible rail or overlay navigation, stacked/split layouts according to available width, and adaptive form columns. Test 320px, 375px, 768px, 1024px and desktop; prevent page-level horizontal scrolling. Essential two-dimensional tables/matrices may use a labeled, keyboard-accessible local scroll region. Do not clip content or fix heights that prevent text enlargement.
