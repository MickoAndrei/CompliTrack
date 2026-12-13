# Component Library Specifications

Every component below defines visual anatomy, variants, spacing (`4px` grid), interactive states, and WCAG 2.2 Level AA accessibility requirements across Web and Flutter.

---

## 1. Universal 14-State Matrix

Every interactive or data-bearing component must account for its applicable states from this canonical 14-state catalog:

| State | Visual & Behavioral Specification |
|---|---|
| `Default` | Base resting appearance using semantic `--surface`, `--text-*`, and `--border-*` tokens. |
| `Hover` | Subtle background shift (`--state-hover` or `--accent-hover`, `120ms ease-out`). Never use hover to reveal hidden mandatory controls. |
| `Focus` | `2px` solid `--focus-ring` outline with `2px` offset (`>= 3:1` contrast) visible on keyboard `:focus-visible`. |
| `Pressed` | Tactile active shift (`--state-pressed` or `--accent-pressed`). |
| `Selected` | High-contrast active indicator (`--accent-subtle` fill + `--accent` text/border or `aria-selected="true"`). |
| `Disabled` | disabled tokens, actual disabled semantics and blocked activation (`disabled` for native controls; `aria-disabled` plus enforcement where needed); keep required explanatory text readable. |
| `Read-only` | Non-editable `--surface-secondary` fill with `1px` `--border-subtle`, full-contrast selectable text, and `Read-Only` badge where appropriate. |
| `Loading` | Inline `16px` spinner (preserving button width) or low-contrast skeleton placeholders matching content layout (minimize layout shift; measure CLS in runtime tests). |
| `Empty` | Centered icon, plain-language explanation (distinguishing empty cycle vs. empty filter result), and one permitted next action. |
| `Error` | `--error` border/text, `alert-circle` icon, and actionable recovery text (`aria-invalid="true"`, `role="alert"`). |
| `Success` | `--success-subtle` fill, `--success` text/border, `check-circle-2` icon, confirmed **only** after backend persistence. |
| `Permission denied` | Calm `--error-subtle` / `--surface` boundary screen or inline lock notice explaining scope restriction without leaking record metadata (`403`). |
| `Offline` | Persistent `--warning-subtle` banner (`wifi-off`) indicating loss of network connectivity and encrypted local draft boundaries. |
| `Synchronization pending` | Persistent `--info-subtle` badge/banner (`refresh-cw`) showing queued mobile items awaiting reconnect and session revalidation. |

**Global Component Prohibitions:**
- Never nest cards inside cards.
- Never hide essential actions behind hover-only opacity transitions.
- Never rely on color alone to convey status or role context.

---

## 2. Component Specifications

### 1. Buttons & Icon Buttons
- **Anatomy**: `inline-flex items-center justify-center gap-2`, `rounded-lg` (`8px`), `font-medium` (`500`), `text-base` (`16px`) or `text-sm` (`14px`) in dense tables, `min-h-[44px]` (`48dp` Flutter), horizontal padding `px-4` (`16px`).
- **Variants**:
  - `Primary`: `bg-accent text-accent-fg hover:bg-accent-hover active:bg-accent-pressed`. Max **one** dominant primary button per task/section.
  - `Secondary`: `bg-surface text-text-primary border border-border-strong hover:bg-state-hover active:bg-state-pressed`.
  - `Ghost`: `bg-transparent text-text-secondary hover:bg-state-hover hover:text-text-primary`.
  - `Danger`: `bg-error text-error-fg hover:opacity-95` (reserved for destructive/irreversible confirmations like `Revoke Grant` or `Suspend Account`).
- **Icon-Only Buttons**: Minimum `44×44px` hit box (`p-2.5` around `18–20px` Lucide icon). Must include `aria-label` + keyboard/hover tooltip.

### 2. Text Inputs & Text Areas
- **Anatomy**: Vertical stack (`gap-1.5` / `6–8px`): persistent visible `<label>` (`text-sm font-medium text-text-secondary`) + required/optional indicator -> input box (`min-h-[44px] px-3 py-2 rounded-lg bg-surface border border-border-control text-base text-text-primary placeholder:text-text-muted`) -> helper or error message (`text-sm`).
- **States**: `default`, `focus` (`border-accent` + `2px` `--focus-ring` outline), `error` (`border-error bg-error-subtle/30`, `aria-invalid="true"`, `aria-describedby="<id>-error"`), `disabled`, `read-only`.

### 3. Dropdowns, Select Inputs & Comboboxes
- **Select Anatomy**: Native `<select>` styled with `min-h-[44px] px-3 pr-10 rounded-lg bg-surface border border-border-control` and trailing `chevron-down` (`16px`), or accessible ARIA combobox (`role="combobox"`, `aria-expanded`, arrow-key navigation) for large personnel/unit registries. Always provide an explicit default prompt (e.g., `Select organizational unit…`).
- **Action Menu Anatomy**: Trigger button (`aria-haspopup="menu"`, `aria-expanded`) -> elevated menu (`bg-surface-elevated border border-border-strong rounded-xl shadow-md p-1.5 min-w-[200px]`), `min-h-[44px]` items, arrow-key navigation, `Escape` close.

### 4. Search Fields
- **Anatomy**: `min-h-[44px]` input with leading `search` (`18px` `--text-muted`) and trailing clear (`x`) icon button (`44×44px` hit area when non-empty).
- **Behavior**: Debounce server queries (`300ms`), preserve query in URL query params on desktop registries, and announce result count via `aria-live="polite"`.

### 5. Filters
- **Anatomy**: Horizontal wrap bar (`flex flex-wrap items-center gap-3`) of compact selects/popovers + removable active filter chips (`bg-accent-subtle text-accent rounded-full px-3 py-1 text-xs font-medium`) + `Clear all filters` ghost button.

### 6. Checkboxes & Radio Buttons
- **Anatomy**: `20×20px` visual control with `2px` `--border-control` (`>= 3:1` contrast) wrapped in a `min-h-[44px]` clickable `<label>` row (`gap-3`). Wrap related choices in `<fieldset>` with `<legend>`.

### 7. Date & Time Pickers
- **Anatomy**: Accessible `<input type="date">` / `<input type="datetime-local">` or structured calendar popover with keyboard grid navigation. Always render confirmed dates unambiguously (`Dec 01, 2026` or `2026-12-01`) in `tabular-nums`.

### 8. Status Badges & Role Indicators
- **Anatomy**: `inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md text-xs font-semibold border`.
- **Mandatory Non-Color Rule**: Combine semantic background/text tokens with **both** a `14–16px` Lucide icon **and** canonical V25 status text (e.g., `Officially Closed`, `Pending QML Authorization`, `Blocked`, `Auditor`, `Auditee`).

### 9. Tabs
- **Anatomy**: Horizontal bar (`border-b border-border-subtle`, `gap-2`), each tab `min-h-[44px] px-4 text-sm font-medium`, bottom `2px` `--accent` indicator when `aria-selected="true"`. Supports Left/Right arrow keys and `role="tablist"` / `role="tab"` / `role="tabpanel"`.

### 10. Tooltips
- **Anatomy**: Elevated pill (`px-2.5 py-1.5 rounded-md text-xs shadow-md max-w-xs`).
- **WCAG 2.2 SC 1.4.13**: Trigger on both `hover` and `focus`; dismissible via `Escape`; pointer can hover over tooltip without it closing. Never place essential instructions inside tooltips.

### 11. Contextual Help (`help-circle` / `info`)
- **Requirement**: Place beside unfamiliar page titles, governance gates (e.g., external QML authorization, COI blocks), and dashboard metrics to assist older and non-technical users.
- **Behavior**: Activated by **click, tap, or Enter/Space** (never hover-only). Opens an accessible popover (`role="dialog"` or disclosure panel) with plain-language guidance, a visible close button, and `Escape` dismissal.

### 12. Cards
- **Anatomy**: `bg-surface border border-border-subtle rounded-xl p-5` (`--shadow-sm` in light mode only). Use for KPI summaries, dashboard modules, or mobile stacked records. Never nest cards inside cards.

### 13. Data Tables
- **Anatomy**: Outer container (`bg-surface border border-border-subtle rounded-xl overflow-hidden`) -> Toolbar (Search, Filters, Primary Action) -> Responsive scroll wrapper -> `<table>` with sticky `bg-surface-secondary` `<thead>` (`text-xs font-semibold text-text-secondary border-b border-border-strong`), `min-h-[52px]` body rows (`border-b border-border-subtle hover:bg-state-hover`), and trailing Pagination footer.
- **Row Actions**: Keep primary action visible as a labeled button/link (`Review`, `Inspect`) and group secondary actions in an accessible `Actions` menu.

### 14. Pagination
- **Anatomy**: Footer bar (`px-4 py-3 border-t border-border-subtle flex flex-wrap items-center justify-between gap-4`): item range summary (`Showing 1–25 of 142 CARs` in `tabular-nums`), rows-per-page selector (`15`, `25`, `50`), and `44×44px` `Previous` / page number / `Next` controls with `aria-current="page"`.

### 15. Breadcrumbs
- **Anatomy**: `<nav aria-label="Breadcrumb">` above page `<h1>` (`text-sm text-text-muted flex items-center gap-1.5`), separated by `chevron-right` (`16px`). Current page uses `aria-current="page"` and `text-text-primary font-medium`.

### 16. Sidebars
- **Desktop Anatomy**: Persistent collapsible rail (`256px` expanded / `68px` icon+tooltip collapsed) in `bg-surface-secondary border-r border-border-subtle`, grouped by authorized workspace (`Shared`, `Super Admin`, `ATL`, `Personnel`, `Process Owner`, `Document Controller`). Active link uses `bg-accent-subtle text-accent font-semibold` + `3px` left `--accent` bar.
- **Mobile Anatomy**: Off-canvas drawer (`max-w-[300px]`) with backdrop scrim, focus trap, and close button.

### 17. Navigation Bars (Top Utility Bar)
- **Anatomy**: Sticky `64px` (`h-16`) bar (`bg-surface border-b border-border-subtle px-4 lg:px-8 flex items-center justify-between`): sidebar toggle + breadcrumb/workspace context on left; theme toggle, Notifications bell (`NAV-02` with unread count), Help (`NAV-03`), and My Account menu (`NAV-04`) on right.

### 18. Dialogs (Modals) & Confirmation Controls
- **Modal Anatomy**: Centered dialog (`max-w-lg` or `max-w-2xl`, `bg-surface-elevated border border-border-strong rounded-2xl shadow-lg`) over `--overlay-backdrop`. Header (`text-lg font-semibold` + `44×44px` close `x` button), scrollable body (`p-6`), sticky footer (`px-6 py-4 bg-surface-secondary border-t border-border-subtle flex justify-end gap-3`).
- **Confirmation Dialogs**: Compact modal (`max-w-md`) required before state-changing institutional actions (`Publish Audit Plan`, `Submit Report to Caucus`, `Revoke Designation`, `Record Official QA Closure`). Explicitly states affected record code/title, immediate consequences, and external authorization status.
- **Accessibility**: `role="dialog"`, `aria-modal="true"`, `aria-labelledby`, strict focus trap, `Escape` dismissal, and focus restoration to trigger element.

### 19. Drawers (Slide-Over Panels)
- **Anatomy**: Right-anchored panel (`w-full max-w-xl`, full height) for inspecting details (`Alert Detail`, `Technical Event Detail`, `Finding Detail`, `Readiness Blocker`) while preserving underlying registry filter/scroll context. Follows identical ARIA dialog and focus-trap rules as Modals.

### 20. Notifications (Toast & Alert Banners)
- **Toast Notifications**: Top-right stack (`max-w-sm`), `bg-surface-elevated border border-border-strong rounded-xl shadow-md p-4 flex items-start gap-3`. `role="status"` (`aria-live="polite"`) for confirmations; `role="alert"` (`aria-live="assertive"`) for errors. Auto-dismiss success after `5s`; never auto-dismiss errors/warnings.
- **Alert Banners**: Full-width contextual banner (`rounded-xl p-4 border-l-4 flex items-start gap-3`) for `Info`, `Warning` (acting workspace, pending QML auth, offline), `Error` (COI freeze, legal hold, parity mismatch), and `Success`.

### 21. File Uploads & Physical-Original Verification
- **Anatomy**: Dashed dropzone (`border-2 border-dashed border-border-control rounded-xl p-6 text-center hover:bg-state-hover`) paired with an explicit `Select File` button (`min-h-[44px]`), accepted format/size rules, upload progress bar, and removable file pill.
- **Mandatory Institutional Alternative (`EXE-05`, `QMS-19`)**: On evidence request and fieldwork screens (`SCR-085`, `SCR-097`, `SCR-128`), provide an explicit radio/toggle option: **`Physical original available/presented`** for the Auditee and a distinct **`Physical Original Verified On Site`** action with remarks for the authorized Auditor/verifier.

### 22. Document Cards, Steppers, Timelines & Audit History
- **Document Cards**: Display Document Code (`DPM-CET-01` in `tabular-nums`), Official Title, Revision (`Rev. 03`), Effectivity Date, Lifecycle Badge (`Current Effective`, `Pending Effectivity`, `Superseded`, `Withdrawn`), and Access Badge (`Read-Only Controlled Reference` vs. `Authorized Working Copy`).
- **Step-by-Step Steppers**: Horizontal (desktop) or compact progress header (mobile) stepper showing numbered steps with `Completed` (`check`), `Current` (`aria-current="step"`), and `Upcoming` states.
- **Status Timelines**: Vertical chronological track (`border-l-2 border-border-subtle ml-3 pl-6 space-y-6`) with `12px` status node dots, exact timestamp (`Dec 01, 2026 · 14:15`), actor name + capacity, transition label, and external authorization reference number.
- **Audit History**: Read-only chronological event trail displaying `Timestamp`, `Event Domain` (only the authorized domain; SCR-032 is System-only), `Actor & Capacity`, `Action`, `Target Record`, `Correlation ID`, and explicit `Redacted per privacy/confidentiality scope` markers (`SCR-032`).

### 23. Charts, Skeleton Loaders & Empty States
- **Charts**: Card container with `<h3>` title, contextual help trigger, unit/cycle subtitle, interactive legend, direct value labels, and a `View data table` toggle button.
- **Skeleton Loaders**: Low-contrast `bg-surface-secondary rounded-md animate-pulse` blocks matching incoming row/card dimensions (minimize layout shift; measure CLS in runtime tests), disabled under `prefers-reduced-motion`.
- **Empty States**: Centered container (`py-12 px-6 text-center max-w-md mx-auto`) with `32px` Lucide icon in a `48px` `--surface-secondary` circle, `text-lg font-semibold` heading, plain-language explanation, and **one** permitted action.
