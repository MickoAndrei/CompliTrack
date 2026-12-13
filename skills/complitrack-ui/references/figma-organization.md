# Figma Canvas Organization & Design System Standards

Follow these structural rules so Figma files serve as an unambiguous, traceable source of truth for USTP stakeholders, UI/UX designers, and Laravel/Flutter engineers.

---

## 1. Top-Level Platform Separation

Organize the Figma file by **platform first** using dedicated Figma pages:

- `00 · Foundations & Component Library` (Variables, Typography, Spacing, Icons, Web & Mobile Components)
- `01 · Web Desktop (1440×900)`
- `02 · Web Mobile (390×844)`
- `03 · Native Mobile · Flutter (390×844)`
- `99 · V25 Traceability & Audit Notes` (Optional index frame)

---

## 2. Responsibility Section Hierarchy (Inside Each Platform Page)

Within each platform page, group screens into large labeled **Figma Sections** ordered consistently by CompliTrack responsibility:

1. **`01 · Shared Authentication & Utility`** (`NAV-01`–`NAV-04`: `SCR-001`–`SCR-012`)
2. **`02 · Super Admin (ICT Technical Workspace)`** (`NAV-05`–`NAV-10`: `SCR-013`–`SCR-038`) — *Omit on Native Mobile (`DES-10`)*
3. **`03 · ATL (Audit Team Leader — Cluster Scope)`** (`NAV-11`–`NAV-17`: `SCR-039`–`SCR-077`) — *Summary/Monitor only on Native Mobile*
4. **`04 · Personnel (Dual-Context Auditor + Auditee)`** (`NAV-18`–`NAV-25`: `SCR-078`–`SCR-104`)
5. **`05 · Conditional · Process Owner Responsibility`** (`NAV-26`–`NAV-28`: `SCR-105`–`SCR-114`)
6. **`06 · Conditional · Document Controller Responsibility`** (`NAV-29`: `SCR-115`–`SCR-119`) — *Omit on Native Mobile*

**Mandatory Canvas Callout**: Place a clearly styled external banner at the top of Sections `05` and `06` stating:
> `CONDITIONAL RESPONSIBILITY WORKSPACE — Activated on an existing institutional Person ID via verified authorization. Not an independent login account or fifth primary role.`

---

## 3. Spatial Grid & Frame Flow Rules

Arrange frames inside every responsibility section using a strict two-axis flow:

1. **Horizontal Axis (Left → Right)**: Place **Main Screens** (`Screen type = Main screen`, e.g., `SCR-042 Audit Plans List`, `SCR-054 Cluster Coverage Matrix`, `SCR-058 Submitted Reports Queue`) from left to right in logical workflow order (`240px` horizontal gap between module columns).
2. **Vertical Axis (Top → Bottom)**: Place **Subscreens** (`Screen type = Subscreen`, e.g., `SCR-043` through `SCR-047` under `SCR-042`) directly downward beneath their parent Main Screen (`120px` vertical gap).
3. **Adjacent Overlays & States (To the Right of Trigger Frame)**: Place associated **Modals, Drawers, Popovers, and Interface States** (`Loading`, `Empty`, `Validation Error`, `403 Access Denied`, `COI Frozen`, `Offline Draft`) immediately to the right (`80px` gap) of the specific screen or subscreen that triggers them.

---

## 4. Standard Frame Dimensions & Layer Hygiene

| Platform | Frame Width | Minimum Frame Height | Safe Area / Chrome Guides |
|---|---|---|---|
| **Web Desktop** | `1440px` | `900px` (Hug vertical content for long tables/forms) | `256px` left sidebar + `64px` top utility bar |
| **Web Mobile** | `390px` | `844px` (Hug vertical content) | `56px` sticky mobile header |
| **Native Mobile (Flutter)** | `390px` | `844px` (Hug vertical content) | `47px` top status bar + `80px` bottom `NavigationBar` + `34px` home indicator |

- **Frame Naming Convention**: `[SCR-ID] · [NAV-ID] · [Responsibility] · [Screen Name] — [State]`
  - Example: `SCR-048 · NAV-12 · ATL · Attach External QML Authorization — Attached (Unpublished)`
- **Auto Layout & Variables**:
  - Build all components and screens with **Figma Auto Layout** (`4px` spacing tokens) so text scaling and responsive reflow work automatically.
  - Bind all fills, strokes, and text colors to **Figma Variables** with `Light` and `Dark` modes matching `references/design-tokens.md`.
  - Define explicit **Component Variants** (`Size`, `Variant`, `State`, `Theme`) and **never flatten** editable text, icons, or UI components into raster images.

---

## 5. Canvas Grouping Borders vs. Application UI Borders

- **Canvas Section Frames (Outside App UI)**: Use high-contrast `2px` solid or dashed grouping borders (`#64748B`) and `24px` bold section headers on the Figma canvas to separate modules and workflow branches clearly.
- **Application UI Frames (Inside App UI)**: Do **not** copy those heavy canvas section borders into the application interface; inside the app, follow the restrained `1px` `--border-subtle` / `--border-strong` hierarchy defined in `references/design-tokens.md`.

---

## 6. External Developer & Institutional Governance Annotations

Place all governance notes, requirement tags, and engineering specs in **external annotation cards** beside or above the frame—never mixed into user-facing application copy. Use these canonical V25 annotation badges:

- `[PROVISIONAL LABEL — VAL-QA-06 / VAL-DC-03]` (e.g., `DPM`, `O` vs `OFI`, provisional `CAR Log` columns)
- `[EXTERNAL AUTHORITY — VAL-QA-01/03/07, VAL-DC-02]` (QML/QA signed document upload & parity check)
- `[POLICY-CONFIGURABLE — VAL-RET-01–07]` (Retention schedules, legal holds, auto-disposal disabled)
- `[CONSERVATIVE DEFAULT-DENY — VAL-DC-03]` (Read-only controlled references, physical-original verification option)
- `[DISABLED BY DEFAULT — VAL-QA-02 / DES-12 / DES-13 / DES-15]` (Google Workspace SSO, Redis, Auditor-in-Training)
- `[FALLBACK STATE — VAL-ICT-01/02, VER-01–08]` (`Not monitored`, `Not configured`, offline encrypted temp draft)
- `[FICTIONAL DEMO DATA]` (Clearly marks illustrative names, units, or counts in mockups)

## 7. Read-only coverage audit and safe redesign sequence

1. Inspect the current Figma file structure before creating, moving or editing any frame. Preserve existing platform grouping unless the user authorizes restructuring. Use the existing pages and sections when possible; proposed page names above are defaults, not permission to reorganize.
2. Load the current workbook's UI requirements mapping and UI screen inventory. For V25, the 130 SCR entries are logical inventory entries, not a guaranteed count of physical Figma frames. Shared web screens can require separate desktop and mobile instances; native authentication is also in NAV-01 mapping but absent from the initial native inventory. Record that gap for review; do not invent an SCR ID.
3. Match frames by platform, authorized responsibility, NAV/SCR, purpose, required actions and states. Names alone do not establish coverage. Inspect representative rendering and relevant layers; check prototype connections only if they are accessible.
4. Record one evidence row per applicable SCR/platform pair: SCR, NAV, platform, responsibility, actual frame name, node ID/link, observed coverage, missing actions/states, requirement/dependency references, proposed design action and inspection method. Multiple related frames may map to a single SCR; document reuse explicitly.
5. Use **Not inspected** when access or evidence is incomplete; **Existing** when the required content and actions are present; **Partial** when elements are missing; **Missing** only after the relevant scope was actually searched; **Not applicable** only with a documented platform boundary. Keep, Redesign, Add, Remove and Merge are proposed actions, not evidence of completion. Flag orphan/duplicate frames separately, never delete during audit.
6. Work in batches: Shared + Super Admin; ATL; Personnel; Process Owner + Document Controller; Native Mobile. Batch metadata reads, reuse retrieved results, conserve the user's Figma call budget. If a batch cannot be fully inspected, record the exact remaining scope. Do not claim automated accessibility, interaction or runtime verification from visual inspection.
7. After explicit redesign authorization, update the smallest necessary frame/component set, use reusable variants and Auto Layout, and visually verify the changed frames at target sizes. Keep institutional annotations external; use fictional data. Do not update workbook coverage or design status unless requested, and distinguish proposed changes from actual completed edits.
