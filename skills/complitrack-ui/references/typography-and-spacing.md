# Typography, Spatial Grid & Iconography

## 1. Typeface & Font Loading

- **Primary Typeface**: **Inter** (`400` Regular, `500` Medium, `600` SemiBold, `700` Bold).
  - **Web**: Load via self-hosted WOFF2 assets or Bunny Fonts (`https://fonts.bunny.net/css?family=inter:400,500,600,700`), with system fallback stack: `"Inter", ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif`.
  - **Flutter**: Load via `google_fonts` (`GoogleFonts.interTextTheme(...)`) with bundled fallback so offline/restricted campus networks never fail text rendering.
- **Monospace Typeface** (for technical log `event_id`, `correlation_id`, and JSON/SHA parity hashes only): `ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace`.

---

## 2. Accessible Typography Scale (WCAG 2.2 AA & Older-User Optimized)

Use an **7-step semantic scale** with **`16px` (`1rem`) default body text** to ensure effortless reading for older university faculty and administrative personnel.

| Token | Size | Line Height | Weight | Tracking | Usage |
|---|---|---|---|---|---|
| `--text-xs` | `12px` (`0.75rem`) | `16px` (`1.33`) | `500` / `600` | `+0.01em` | Status badges, table column headers, micro metadata (never for long prose) |
| `--text-sm` | `14px` (`0.875rem`) | `20px` (`1.43`) | `400` / `500` | `0` | Dense table cells, helper text, secondary captions, timestamps, sidebar items |
| `--text-base` | `16px` (`1.0rem`) | `24px` (`1.50`) | `400` / `500` | `0` | **Default body text**, form inputs, labels, checklist items, narrative prose |
| `--text-lg` | `18px` (`1.125rem`) | `26px` (`1.44`) | `600` | `-0.01em` | Card titles, modal titles, drawer headings, subsection headers |
| `--text-xl` | `20px` (`1.25rem`) | `28px` (`1.40`) | `600` | `-0.01em` | Section headings (`<h2>`), workflow step titles |
| `--text-2xl` | `24px` (`1.50rem`) | `32px` (`1.33`) | `600` | `-0.015em` | Main page titles (`<h1>`) on standard subscreens & mobile views |
| `--text-3xl` | `30px` (`1.875rem`) | `38px` (`1.27`) | `700` | `-0.02em` | Primary dashboard `<h1>` titles and hero KPI metric values |

### Typographic Rules

1. **Tabular Numerals (`font-variant-numeric: tabular-nums`)**: Mandatory on all CAR numbers (`CAR-2026-014`), DPM codes (`DPM-CET-01`), dates, times, counts, durations, and table numeric columns so vertical alignment never shifts.
2. **Reading Measure (`60–75ch`)**: Constrain narrative paragraphs, audit finding statements, root-cause descriptions, and Help & Support articles to `max-w-[70ch]` (`~680px`). Do **not** constrain data tables, coverage matrices, or multi-column forms to `70ch`.
3. **Prohibited Text Patterns**:
   - Never use `ALL CAPS` for multi-word sentences or form labels (short uppercase tags `<= 12` chars like `DRAFT` or `SUPERSEDED` are permitted with `+0.04em` tracking).
   - Never use light font weights (`300` or thinner).
   - Never truncate critical institutional identifiers (`CAR No.`, `Person ID`, `DPM Code`) without an accessible tooltip or expandable view.

---

## 3. Strict 4px Spatial Scale

Use the 4px base grid for layout spacing. Document reusable exceptions for typography, icons, strokes, 6px micro spacing, radii, safe areas and intrinsic content sizes. Avoid unexplained arbitrary layout values.

| Scale Step | Pixels | Rem | Tailwind Class | Primary Usage |
|---|---|---|---|---|
| `1` | `4px` | `0.25rem` | `p-1`, `gap-1` | Tight icon-to-badge gap, micro vertical stack |
| `2` | `8px` | `0.50rem` | `p-2`, `gap-2` | Icon-to-label gap inside buttons, adjacent button spacing (`>= 8px` touch buffer) |
| `3` | `12px` | `0.75rem` | `p-3`, `gap-3` | Compact table cell vertical padding, form label-to-input stack (`8–12px`) |
| `4` | `16px` | `1.00rem` | `p-4`, `gap-4` | Standard mobile screen padding, form field-to-field vertical gap, card compact padding |
| `5` | `20px` | `1.25rem` | `p-5`, `gap-5` | Standard card and drawer internal padding |
| `6` | `24px` | `1.50rem` | `p-6`, `gap-6` | Desktop section spacing, modal padding, grid column gutters |
| `8` | `32px` | `2.00rem` | `p-8`, `gap-8` | Desktop main workspace padding, major workflow block separation |
| `12` | `48px` | `3.00rem` | `py-12`, `h-12` | Empty state vertical breathing room, primary mobile touch bar height |
| `16` | `64px` | `4.00rem` | `h-16`, `pb-16` | Top utility bar height (`64px`), bottom scroll clearance |

### Interactive Target Geometry

- **Minimum Touch / Click Target**: `44px × 44px` on Web (`min-h-[44px] min-w-[44px]`) and `48dp × 48dp` on Flutter.
- **Adjacent Control Separation**: Maintain at least `8px` (`gap-2`) between interactive buttons, pagination controls, and row action icons to prevent accidental taps.

---

## 4. Iconography Standards (Lucide)

Use **Lucide** outline icons exclusively across Figma, Laravel Blade (`mallardduck/blade-lucide-icons`), and Flutter (`lucide_icons_flutter`).

- **Stroke & Style**: `1.75px`–`2px` uniform outline stroke with rounded caps and joins. Never mix filled icons, duotone icons, or emojis as UI icons.
- **Standardized Sizes**:
  - `16px` (`size-4`): Inline status badges, breadcrumb chevrons, table sort arrows, input prefix/suffix icons.
  - `18px` (`size-[18px]`): Standard buttons, sidebar navigation items, form validation icons, contextual help triggers.
  - `20px` (`size-5`): Top utility bar actions, alert banner icons, section header icons.
  - `24px`–`32px` (`size-6`–`size-8`): Empty state headers, upload dropzone icons, 403/401 state emblems.
- **Optical Alignment**: Always center icons vertically with adjacent text (`inline-flex items-center gap-2`).
- **Descriptive Labels & Accessibility**: Place descriptive text labels beside unfamiliar icons. Every standalone icon button must include an explicit `aria-label` (Web) or `tooltip` / `Semantics` label (Flutter) plus a visible tooltip on hover/focus.

### Canonical CompliTrack Icon Mapping

| Concept | Lucide Icon Name | Usage Context |
|---|---|---|
| Dashboard / Overview | `layout-dashboard` | Super Admin, ATL, and Personnel dashboards |
| Audit Plans / Calendar | `calendar-check` / `clipboard-list` | Audit Plans (`NAV-12`), Schedules (`NAV-22`) |
| Audit Execution / Checklist | `list-checks` | Assigned Audits (`NAV-19`), Fieldwork (`NAV-31`) |
| Caucus / Deliberation | `users` / `shield-alert` | Closed-door caucus (`SCR-059`), COI warnings |
| CAR / Corrective Action | `file-warning` / `wrench` | CAR Management (`NAV-15`, `NAV-27`), My Corrective Actions (`NAV-24`) |
| Verification / Endorsement | `badge-check` | CAR Verification (`NAV-21`), ATL Concurrence |
| QMS Documents / Standards | `folder-open` / `file-text` | QMS Documents (`NAV-17`, `NAV-25`, `NAV-28`, `NAV-29`) |
| Read-Only / Locked Record | `lock` | Published plans, officially closed CARs, legal holds |
| External Authorization | `file-signature` / `upload` | Attaching QML/QA signed PDFs (`SCR-048`, `SCR-063`, `SCR-068`) |
| Physical-Original Verified | `eye` / `file-check-2` | Physical verification alternative without scanning (`SCR-097`, `SCR-128`) |
| Contextual Help | `help-circle` / `info` | Click/tap/keyboard help triggers beside titles & gates |
| Activity Logs / Security | `scroll-text` / `shield` | System Activity Logs (`NAV-09`), Access Management (`NAV-08`) |
| Notifications | `bell` | Notifications Center (`NAV-02`) |
| Offline / Sync Status | `wifi-off` / `refresh-cw` | Mobile offline draft & reconnection states (`NAV-30`–`33`) |
