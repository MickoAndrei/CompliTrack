# Dashboards, Data Visualization & Data Table Standards

## 1. Dashboard Architecture Principles

Dashboards in CompliTrack are **actionable operational workspaces**, never decorative executive posters.

- **Zero Fabricated Metrics**: Never display dummy compliance percentages, invented uptime scores, or sample counts as live data. If a cycle has no published audits or a telemetry probe is unconfigured, display the explicit empty or `Not monitored` state (`ATD-01`, `D-04`).
- **Mockup Disclosure**: Any demonstration numbers shown in Figma mockups or prototypes must be clearly labeled `[FICTIONAL DEMO DATA]` in external canvas annotations.
- **Role Isolation**: Users see only metrics and queues permitted for their active verified responsibility scope.

---

## 2. Role-Specific Dashboard Blueprints

### A. Super Admin Technical Overview (`NAV-05`, `SCR-013`, `D-01`–`D-09`)

Strictly technical and operational. **Must exclude** all audit findings, CAR counts, compliance rates, and confidential audit content (`D-08`, `RPT-02`).

1. **Account Status Strip (3 KPI Tiles)**:
   - `Total Accounts` (`D-01`): All registered institutional accounts including inactive; excludes archived/test identities. Links to `User Management`.
   - `Active Accounts` (`D-02`): Enabled and activated personnel accounts (not "online users").
   - `Pending Activation` (`D-03`): Provisioned accounts awaiting initial activation; explicitly excludes pending auditor assignments.
2. **Measured Service Health Grid (`D-04`, `D-06`)**:
   - Individual status cards for: `Web Application`, `MongoDB (Authoritative Writer)`, `Socket.IO Real-Time`, `Document Storage`, `Mobile API`, `ONLYOFFICE Document Server`, and `Optional Redis Cache` (defaulting to `Not configured — Disabled by baseline` per `DES-15`).
   - Each card shows measured status (`Operational`, `Degraded`, `Unavailable`, `Unknown`, `Not monitored` (and `Not configured` for disabled optional services)), last check timestamp, and click-to-inspect `Service Health Drawer` (`SCR-014`).
3. **Backup & Restoration Drill Card (`D-05`, `DES-01`)**:
   - Displays **Last Successful Backup (encryption status separately verified)** and **Last Verified Restoration Drill** as two distinct metrics with timestamps and overdue warning badges.
4. **Actionable Technical Exceptions (`D-07`)**:
   - Prioritized list of failed imports, overdue periodic access reviews (`UM-229`–`234`), or service errors with direct resolution links.
5. **Recent Technical Activity (`LOG-01`–`02`)**:
   - Compact preview of latest `System`-domain events linking to `System Activity Logs` (`NAV-09`).

### B. ATL Exception-Driven Dashboard (`NAV-11`, `SCR-039`, `ATD-01`–`ATD-14`)

Follows the V25 preferred exception-driven flow strictly scoped to the ATL's assigned cluster:

1. **Audit Cycle Selector Bar (`ATD-01`)**:
   - Dropdown defaulting to the current active IQA cycle within the authorized cluster; past cycles remain selectable; completed audit execution is locked while independently authorized outstanding CAR tasks remain actionable.
2. **Deployment Readiness Strip (`ATD-02`)**:
   - Prominent status banner displaying **`Ready for Deployment`**, **`Needs Attention`**, or **`Blocked`** with exact plain-language rationale (e.g., `2 assigned units lack conflict-free auditors; QML authorization pending`) and direct link to `Readiness Blocker Drawer` (`SCR-040`). Unknown prerequisites never render as `Ready`.
3. **Blockers & Exceptions Panel (`ATD-04`–`ATD-08`)**:
   - Actionable cards for: missing DPM coverage, COI conflicts, unconfirmed audit sessions, frozen/suspended auditor assignments, and overdue post-audit CARs.
4. **ATL Decision Queue (`ATD-09`–`ATD-12`)**:
   - Prioritized triage list of submitted unit/DPM audit reports awaiting caucus review, CAR closure recommendations awaiting ATL concurrence, and deadline extension requests.
5. **Cluster Quick Links**:
   - Direct navigation shortcuts to `Audit Plans`, `Audit Monitoring`, `Audit Report Review`, and `CAR Management`.

### C. Personnel Dual-Context Dashboard (`NAV-18`, `SCR-078`, `AUDD-01`–`AUDD-15`)

Supports one institutional account holding simultaneous `Auditor` and `Auditee` / `Process Owner` responsibilities without role confusion:

1. **Acting Workspace Banner (`SCR-079`, if active)**:
   - Full-width warning banner when operating under a time-bound acting/OIC designation, showing principal scope and expiration date.
2. **Dual-Context Summary Panels (`AUDD-01`–`AUDD-02`)**:
   - Side-by-side summary cards clearly distinguishing **Assigned Auditor Duties** (role-context chip + `Auditor` label + assigned target units) from **Home-Unit Auditee / Process Owner Obligations** (role-context chip + `Auditee` / `Process Owner` label + home unit). Ordinary personnel without auditor assignments see only the Auditee panel.
3. **Role Context Filter (`AUDD-03`)**:
   - Segmented filter pills (`All Tasks`, `Auditor`, `Auditee / Process Owner`). **Note**: Presentation filter only; server-side scope governs all data visibility.
4. **Deadline-Prioritized Action Queue**:
   - Unified chronological list of urgent tasks (`Overdue` first, then nearest due date), each tagged with explicit role pill, unit/DPM code, exact due date, and primary action button.
5. **Next 7-Day Schedule Strip (`AUDD-11`)**:
   - Compact schedule of upcoming audit sessions (both sessions the user conducts as Auditor and sessions occurring in the user's home unit) with venue/mode and session detail popover (`SCR-080`).

---

## 3. Data Visualization & Chart Rules

| Visualization Type | Best Used For | Required Elements & Guardrails |
|---|---|---|
| **KPI Metric Card** | Account counts, open CAR totals, completion fractions | Label, `tabular-nums` value, contextual help icon, optional comparison subtitle, link to source table |
| **Horizontal Progress Bar** | Audit plan execution progress, CAR task completion | Determinate bar (`--accent` or `--success`), exact fraction (`12 of 15 completed`), percentage label |
| **Grouped / Stacked Bar Chart** | Findings by clause/unit (`RPT-05`), CAR aging buckets (`RPT-07`) | X/Y axis labels with units, direct bar value labels, colorblind-safe `--chart-*` palette, `View data table` toggle |
| **Line Chart** | Multi-cycle finding recurrence or closure turnaround trends | Clear data point markers (`6px` circles), exact hover/focus tooltips, dashed/solid line differentiation |
| **Donut Chart** | Small categorical breakdowns (`<= 4` slices, e.g., `Compliant / Observation / Nonconformity`) | Center total metric, external legend with exact counts & percentages; use a horizontal bar chart if categories exceed 4 |
| **Unit × DPM Coverage Matrix (`SCR-054`)** | ATL Audit Monitoring across cluster units and DPMs | Sticky row/column headers, cell status badge (icon + code, never color alone), click-to-open `Assignment Detail Drawer` |

---

## 4. Enterprise Data Table Standards

1. **Consistent Toolbar Anatomy**:
   - **Left**: Search input (`min-w-[260px]`) + primary facet filters (`Cycle`, `Status`, `Unit / Cluster`).
   - **Right**: Secondary utility actions (`Export Working CSV/XLSX` where authorized) + **one** dominant primary creation CTA (`+ Prepare Audit Plan`, `+ Import HR Roster`).
2. **Column Alignment & Typography**:
   - Left-align text, names, titles, and status badges.
   - Right-align numeric counts and durations.
   - Format all identifiers (`CAR No.`, `DPM Code`, `Person ID`) and dates (`MMM DD, YYYY`) in `tabular-nums`.
3. **Long-Text Handling**:
   - Constrain narrative columns (e.g., Finding Statement or Root Cause) to `max-w-xs` with 2-line clamp (`line-clamp-2`) and an accessible `View full details` drawer/modal trigger—never clip critical IDs or status labels.
4. **Discoverable Row Actions**:
   - Provide an explicit primary row button (`Open`, `Review`, `Verify`) plus a `44×44px` `More actions` (`ellipsis`) dropdown for secondary actions (`Reassign`, `View History`, `Extend Deadline`).
   - Visually disable or hide actions prohibited by permission/COI/legal-hold rules, explaining why when disabled.
5. **Required Table States**:
   - **Loading**: 5–8 skeleton rows matching exact column widths.
   - **Empty (No Data)**: Domain-specific empty state with single permitted next action.
   - **Empty (Filtered)**: `No records match your current filters` + `Clear all filters` button.
   - **Error**: Inline alert banner with exact error message and `Retry` button.
   - **Permission-Restricted (`403`)**: Clear scope boundary message without leaking restricted record counts or titles.
