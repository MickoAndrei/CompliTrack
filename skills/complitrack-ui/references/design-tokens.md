# Semantic Design Token System

Never hardcode hex colors, pixel radii, or arbitrary shadows inside Blade templates, CSS rules, or Flutter widgets. Reference semantic tokens consistently across **Figma Variables**, **Tailwind CSS v4 `@theme`**, and **Flutter `ThemeExtension`**.

---

## 1. Brand & Institutional Accent Policy

- **Preservation & Provisional Accent Rule**: Preserve CompliTrack's verified USTP institutional brand colors whenever provided by the project configuration. When no established hex specification is present in the workspace, CompliTrack uses a deep institutional navy-blue (`#1B4965` Light / `#6BB5E0` Dark) aligned with USTP's academic and quality-assurance identity.
  - **Governance Note**: Marked `[PROVISIONAL — Confirm with USTP Brand/QMS]`. Do not introduce arbitrary decorative brand colors. When official USTP brand hex values are confirmed, recalculate the complete accent family including foreground, hover, pressed, selected, focus and adjacent surfaces before changing it.
- **Strict Separation of Colors**:
  - **Primary Accent (`--accent`)**: Reserved exclusively for primary CTAs, active navigation indicators, selected tabs, links, and focus highlights. Never use for large page backgrounds.
  - **Semantic Status Colors (`--success`, `--warning`, `--error`, `--info`)**: Reserved exclusively for system/workflow statuses. Never use status colors as decorative accents.
  - **Dual-Role Context Indicators (`AUDD-01`)**: Use dedicated responsibility-context tokens, separate from semantic status tokens, always paired with explicit text labels. Default to neutral context chips with text and distinct icons; do not imply that an Auditee role is a warning.

---

## 2. Color Tokens & Verified WCAG 2.2 AA Contrast Ratios

The listed numeric foreground/background pairs have been recalculated using WCAG relative luminance. These are token-level checks, not a claim of rendered **WCAG 2.2 Level AA** conformance. Applicable thresholds are (`>= 4.5:1` for normal text; `>= 3.0:1` for large text, borders, focus rings, and chart graphics).

### Surface, Text & Border Tokens

| Semantic Token | Light Mode | Dark Mode | Verified Contrast (Light / Dark) | Usage |
|---|---|---|---|---|
| `--bg` | `#F8FAFC` | `#0F141A` | Base canvas | Application page background |
| `--surface` | `#FFFFFF` | `#161D26` | Primary container | Cards, tables, forms, main panels |
| `--surface-secondary` | `#F1F5F9` | `#1E2733` | Secondary container | Sidebar rail, table headers, read-only wells |
| `--surface-elevated` | `#FFFFFF` | `#232E3C` | Elevated overlay | Modals, drawers, dropdowns, popovers |
| `--text-primary` | `#0F172A` | `#F1F5F9` | `17.85:1` / `15.49:1` on `surface` | Headings, primary table cells, body copy |
| `--text-secondary` | `#334155` | `#CBD5E1` | `10.35:1` / `11.43:1` on `surface` | Supporting descriptions, form labels, secondary cells |
| `--text-muted` | `#526071` | `#94A3B8` | `6.42:1` / `6.62:1` on `surface` | Timestamps, helper text, metadata captions |
| `--text-disabled` | `#94A3B8` | `#64748B` | Exempt (paired with disabled state) | Disabled inputs and unavailable labels |
| `--border-subtle` | `#E2E8F0` | `#273342` | `1px` structural divider | Table row dividers, subtle card outlines |
| `--border-strong` | `#CBD5E1` | `#3B4B5E` | `1px–2px` section boundary | Grouping panels, sticky headers, dark-mode overlays |
| `--border-control` | `#64748B` | `#7C8FA6` | `4.76:1` / `5.12:1` on `surface` | Text inputs, selects, checkboxes, radio borders (`>= 3:1` AA) |

### Interactive & Accent Tokens

| Semantic Token | Light Mode | Dark Mode | Verified Contrast (Light / Dark) | Usage |
|---|---|---|---|---|
| `--accent` | `#1B4965` | `#6BB5E0` | `9.60:1` / `7.52:1` on `surface` | Primary button fill, links, active nav indicator |
| `--accent-hover` | `#13354A` | `#86C5E9` | Hover shift | Primary button and link hover state |
| `--accent-pressed` | `#0D2535` | `#52A2D1` | Active press shift | Primary button active/pressed state |
| `--accent-fg` | `#FFFFFF` | `#091520` | `9.60:1` / `8.17:1` on `accent` | Text and icons inside solid `--accent` buttons |
| `--accent-subtle` | `#EBF3F9` | `#172C3D` | `8.56:1` / `6.36:1` (`accent` on `subtle`) | Active sidebar row, selected table row, soft tint |
| `--focus-ring` | `#1D4ED8` | `#93C5FD` | `6.70:1` / `9.41:1` on `surface` | `2px` solid keyboard focus outline (`>= 3:1` AA) |
| `--state-hover` | `#F1F5F9` | `#1E2733` | Subtle surface shift | Secondary/ghost button & table row hover |
| `--state-pressed` | `#E2E8F0` | `#273342` | Pressed surface shift | Secondary/ghost button active press |
| `--state-disabled-bg` | `#F1F5F9` | `#1A222C` | Visually muted fill | Disabled button/input background |

### Semantic Status & Dual-Role Tokens

| Semantic Token | Light Mode | Dark Mode | Verified Contrast | Usage |
|---|---|---|---|---|
| `--success` | `#15693B` | `#4ADE80` | `6.39:1` / `8.78:1` on `subtle` | `Published`, `Officially Closed`, `Compliant (C)`, `Operational` |
| `--success-subtle` | `#ECFDF3` | `#102A1E` | Badge/banner fill | Background for positive status badges & alerts |
| `--success-fg` | `#FFFFFF` | `#052E16` | `6.74:1` / `8.55:1` on `success` | Text on solid success buttons/pills |
| `--warning` | `#92400E` | `#FBBF24` | `6.84:1` / `9.48:1` on `subtle` | `Pending External Auth`, `Needs Attention`, `Observation (O)` |
| `--warning-border` | `#B45309` | `#F59E0B` | `5.02:1` / `7.90:1` on `surface` | Warning alert left border & graphical icon (`>= 3:1`) |
| `--warning-subtle` | `#FFFBEB` | `#2E2009` | Badge/banner fill | Background for warning badges |
| `--warning-fg` | `#FFFFFF` | `#1C1102` | `7.09:1` / `11.13:1` | Text on solid warning indicators |
| `--error` | `#B91C1C` | `#F87171` | `5.91:1` / `6.04:1` on `subtle` | `Blocked`, `Overdue`, `Nonconformity (NC)`, `N`, `Failed`, `403` |
| `--error-subtle` | `#FEF2F2` | `#321518` | Badge/banner fill | Background for error banners, validation messages & NC badges |
| `--error-fg` | `#FFFFFF` | `#2B090C` | `6.47:1` / `6.62:1` on `error` | Text on solid destructive buttons (`Revoke`, `Suspend`) |
| `--info` | `#1D4ED8` | `#60A5FA` | `6.16:1` / `6.05:1` on `subtle` | `Assigned`, `In Verification`, `Advisory` |
| `--info-subtle` | `#EFF6FF` | `#15253E` | Badge/banner fill | Background for informational banners |
| `--info-fg` | `#FFFFFF` | `#091933` | `6.70:1` / `6.89:1` on `info` | Text on solid informational pills |

---

## 3. Data Visualization & Chart Tokens

Six-series palette (not certified colorblind-safe) (every series verified `>= 5.0:1` against `--surface` in both themes; always pair with direct data labels or distinct dash/pattern styles):

| Token | Light Mode | Dark Mode | Light Contrast | Dark Contrast | Semantic Mapping |
|---|---|---|---|---|---|
| `--chart-1` | `#1B4965` | `#6BB5E0` | `9.60:1` | `7.52:1` | Primary metric / Completed / Closed |
| `--chart-2` | `#0F766E` | `#2DD4BF` | `5.47:1` | `9.11:1` | On-schedule / Verified / Compliant |
| `--chart-3` | `#B45309` | `#FBBF24` | `5.02:1` | `10.16:1` | Pending / In Progress / Observations |
| `--chart-4` | `#6D28D9` | `#C084FC` | `7.10:1` | `6.42:1` | Secondary cohort / Comparative cycle |
| `--chart-5` | `#BE123C` | `#FB7185` | `6.29:1` | `6.30:1` | Overdue / Nonconformities (NC) |
| `--chart-6` | `#475569` | `#94A3B8` | `7.58:1` | `6.62:1` | Unscheduled / Historical / Neutral baseline |

---

## 4. Elevation, Overlays, Radii & Motion Tokens

| Category | Token | Value | Usage |
|---|---|---|---|
| **Overlay** | `--overlay-backdrop` | `rgba(15, 23, 42, 0.55)` (Light) / `rgba(0, 0, 0, 0.72)` (Dark) | Modal and mobile drawer backdrop scrim |
| **Shadow** | `--shadow-sm` | `0 1px 2px rgba(15, 23, 42, 0.05)` (Light) / `none` (Dark) | Subtle card lift on light surfaces only |
| **Shadow** | `--shadow-md` | `0 4px 12px rgba(15, 23, 42, 0.08)` (Light) / `0 0 0 1px #3B4B5E` (Dark) | Dropdowns, tooltips, sticky popovers |
| **Shadow** | `--shadow-lg` | `0 12px 28px rgba(15, 23, 42, 0.14)` (Light) / `0 0 0 1px #3B4B5E` (Dark) | Modals and slide-over drawers |
| **Radius** | `--radius-sm` | `6px` (`rounded-md`) | Status badges, checkboxes, compact tags |
| **Radius** | `--radius-md` | `8px` (`rounded-lg`) | Buttons, form inputs, select controls, sidebar nav items |
| **Radius** | `--radius-lg` | `12px` (`rounded-xl`) | Cards, data table containers, alert banners |
| **Radius** | `--radius-xl` | `16px` (`rounded-2xl`) | Modals, slide-over drawers, mobile bottom sheets |
| **Radius** | `--radius-full` | `9999px` (`rounded-full`) | User avatars, pill filters, status dots |
| **Motion** | `--duration-fast` | `120ms` (`ease-out`) | Hover states, focus transitions, toggles |
| **Motion** | `--duration-normal` | `180ms` (`ease-out`) | Dropdowns, accordions, modal/drawer open |
| **Motion** | `--duration-slow` | `240ms` (`ease-in-out`) | Mobile drawer slide transitions (disabled under `prefers-reduced-motion`) |

---

## 5. Theme Switching Governance

1. **Default Behavior**: Respect OS preference (`prefers-color-scheme` on Web; `ThemeMode.system` in Flutter).
2. **User Override**: Provide an explicit `System` / `Light` / `Dark` selector in `My Account` (`NAV-04`) and top utility header, persisted in `localStorage['complitrack_theme']` (Web) or `SharedPreferences` (Flutter).
3. **Anti-FOUC**: Execute theme class resolution inline inside `<head>` before stylesheet evaluation so dark-mode users never experience a white screen flash.

## 6. Role context and contrast scope

Use `--role-auditor`, `--role-auditee`, and `--role-owner` aliases to text-primary, with corresponding `--role-*-subtle` aliases to surface-secondary by default. Distinguish them with explicit text and icons; never use warning as a role indicator. If distinct hues are introduced, verify each pair in both themes and propagate to Figma, CSS and Flutter. The table ratios apply only to the listed pairs; verify rendered states, overlays, disabled/readonly distinctions, adjacent chart segments and focus against the actual backgrounds. The chart palette is not independently certified colorblind-safe; pair colors with patterns/labels and test.

## 7. Additional interaction contrast check (revision 2.0)

Independent relative-luminance calculation using the specified hex values tested 40 pairs in both themes (80 checks). All meet the stated threshold for these combinations. The lowest normal-text ratio across these pairs is 5.36:1; lowest UI/graphical ratio is 4.15:1. This does not establish adjacent chart-series distinguishability, alpha-composited states, or rendered accessibility. Retest if colors change.

| Pair | Light | Dark | Threshold |
|---|---:|---:|---:|
| `text-primary` on `bg` | 17.06:1 | 16.88:1 | 4.5:1 |
| `text-primary` on `surface` | 17.85:1 | 15.49:1 | 4.5:1 |
| `text-primary` on `surface-secondary` | 16.30:1 | 13.76:1 | 4.5:1 |
| `text-primary` on `surface-elevated` | 17.85:1 | 12.55:1 | 4.5:1 |
| `text-secondary` on `bg` | 9.90:1 | 12.46:1 | 4.5:1 |
| `text-secondary` on `surface` | 10.35:1 | 11.43:1 | 4.5:1 |
| `text-secondary` on `surface-secondary` | 9.45:1 | 10.15:1 | 4.5:1 |
| `text-secondary` on `surface-elevated` | 10.35:1 | 9.26:1 | 4.5:1 |
| `text-muted` on `bg` | 6.14:1 | 7.21:1 | 4.5:1 |
| `text-muted` on `surface` | 6.42:1 | 6.62:1 | 4.5:1 |
| `text-muted` on `surface-secondary` | 5.86:1 | 5.88:1 | 4.5:1 |
| `text-muted` on `surface-elevated` | 6.42:1 | 5.36:1 | 4.5:1 |
| `accent-fg` on `accent` | 9.60:1 | 8.17:1 | 4.5:1 |
| `accent-fg` on `accent-hover` | 12.84:1 | 9.81:1 | 4.5:1 |
| `accent-fg` on `accent-pressed` | 15.75:1 | 6.53:1 | 4.5:1 |
| `border-control` on `bg` | 4.55:1 | 5.58:1 | 3:1 |
| `focus-ring` on `bg` | 6.41:1 | 10.26:1 | 3:1 |
| `border-control` on `surface` | 4.76:1 | 5.12:1 | 3:1 |
| `focus-ring` on `surface` | 6.70:1 | 9.41:1 | 3:1 |
| `border-control` on `surface-secondary` | 4.34:1 | 4.55:1 | 3:1 |
| `focus-ring` on `surface-secondary` | 6.12:1 | 8.36:1 | 3:1 |
| `border-control` on `surface-elevated` | 4.76:1 | 4.15:1 | 3:1 |
| `focus-ring` on `surface-elevated` | 6.70:1 | 7.62:1 | 3:1 |
| `accent` on `accent-subtle` | 8.56:1 | 6.36:1 | 4.5:1 |
| `accent` on `surface` | 9.60:1 | 7.52:1 | 4.5:1 |
| `warning-border` on `surface` | 5.02:1 | 7.90:1 | 3:1 |
| `success` on `success-subtle` | 6.39:1 | 8.78:1 | 4.5:1 |
| `success-fg` on `success` | 6.74:1 | 8.55:1 | 4.5:1 |
| `warning` on `warning-subtle` | 6.84:1 | 9.48:1 | 4.5:1 |
| `warning-fg` on `warning` | 7.09:1 | 11.13:1 | 4.5:1 |
| `error` on `error-subtle` | 5.91:1 | 6.04:1 | 4.5:1 |
| `error-fg` on `error` | 6.47:1 | 6.62:1 | 4.5:1 |
| `info` on `info-subtle` | 6.16:1 | 6.05:1 | 4.5:1 |
| `info-fg` on `info` | 6.70:1 | 6.89:1 | 4.5:1 |
| `chart-1` on `surface` | 9.60:1 | 7.52:1 | 3:1 |
| `chart-2` on `surface` | 5.47:1 | 9.11:1 | 3:1 |
| `chart-3` on `surface` | 5.02:1 | 10.16:1 | 3:1 |
| `chart-4` on `surface` | 7.10:1 | 6.42:1 | 3:1 |
| `chart-5` on `surface` | 6.29:1 | 6.30:1 | 3:1 |
| `chart-6` on `surface` | 7.58:1 | 6.62:1 | 3:1 |
