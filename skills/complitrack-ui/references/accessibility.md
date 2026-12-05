# Accessibility & Older-User Usability Specification (WCAG 2.2 Level AA)

CompliTrack is intended for university faculty, instructors, administrative staff, and senior institutional officials. Accessibility is a core functional requirement, not an optional polish step.

---

## 1. Contrast Requirements (WCAG 2.2 AA)

| Element Category | Minimum Ratio | CompliTrack Standard |
|---|---|---|
| **Normal Body Text (`< 24px` regular or `< 18.66px` bold)** | `4.5:1` | All primary (`>= 15.4:1`), secondary (`>= 9.9:1`), and muted (`>= 5.8:1`) text tokens exceed `4.5:1` in Light and Dark modes. |
| **Large Text (`>= 24px` regular or `>= 18.66px` bold)** | `3.0:1` | All headings (`20px–30px` SemiBold/Bold) exceed `7.5:1`. |
| **Interactive Component Boundaries (`WCAG 1.4.11`)** | `3.0:1` | Inputs, selects, checkboxes, and radio borders use `--border-control` (`4.76:1` Light / `5.12:1` Dark against `--surface`). |
| **Graphical Objects & Chart Series (`WCAG 1.4.11`)** | `3.0:1` | Status icons, focus rings (`>= 6.4:1`), and all 6 chart colors (`>= 5.0:1`) exceed `3.0:1`. |

---

## 2. Enhanced CompliTrack Touch Targets & Motor Ergonomics

WCAG 2.2 AA SC 2.5.8 generally requires 24×24 CSS pixels, with exceptions. CompliTrack adopts a stricter 44px web / 48dp Flutter target standard for older users. The 44px enhanced WCAG criterion is AAA (2.5.5).

- **Minimum Interactive Size**: Every clickable or tappable control (buttons, icon buttons, table row actions, pagination buttons, tabs, checkboxes, close icons) must have an active target of at least **`44px × 44px`** on Web and **`48dp × 48dp`** on Flutter.
- **Target Spacing**: Maintain at least **`8px` (`gap-2`)** between adjacent interactive targets so users with tremors or reduced dexterity do not trigger neighboring destructive or navigation actions.
- **No Precision Drag-Only Interactions**: Every drag-and-drop file upload or reordering control must offer a standard keyboard/tap button alternative (`Browse Files`, `Move Up / Move Down`).

---

## 3. Keyboard Navigation & Visible Focus (WCAG 2.2 keyboard/focus requirements including 2.1.1, 2.4.7, 2.4.11; enhanced 2.4.13 is AAA)

1. **High-Contrast Focus Ring**: Every focusable element must display a `2px` solid `--focus-ring` outline with a `2px` offset (`focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-focus-ring`). Never suppress outlines with `outline-none` without providing this replacement.
2. **Skip-to-Content Link**: Provide a visually hidden `Skip to main content` anchor as the first tabbable element on every Web page, becoming prominently visible on focus.
3. **Logical Tab Order**: DOM and Flutter widget order must match visual reading order (`Header` -> `Sidebar` -> `Page Header & Filters` -> `Main Content` -> `Pagination`). Avoid positive `tabindex` values (`tabindex="1+"`).
4. **Modal & Drawer Focus Management**:
   - Opening a modal or modal drawer moves keyboard focus to the dialog title or first interactive control.
   - `Tab` and `Shift+Tab` cycle strictly within the open modal dialog (`focus trap`).
   - Pressing `Escape` closes the dialog (prompting confirmation only if dirty form data exists) and restores focus to the exact button that opened it.

---

## 4. Screen Reader & Semantic Markup

- **Landmarks**: Use semantic `<header>`, `<nav aria-label="...">`, `<main id="main-content">`, and `<aside>` elements.
- **Live Announcements**:
  - Use `role="status"` (`aria-live="polite"`) for non-intrusive updates (search result counts, draft saved timestamps, filter updates).
  - Use `role="alert"` (`aria-live="assertive"`) for validation error summaries, COI freezes, and session expiration warnings.
- **Descriptive Labels**:
  - Every form control must be programmatically associated with a visible `<label for="...">`.
  - Every icon-only button must have a specific `aria-label` (e.g., `aria-label="Inspect CAR-2026-014 details"` rather than generic `aria-label="View"`).
  - Place descriptive labels beside unfamiliar icons so users never have to guess icon meanings.
  - Table headers must use `<th scope="col">` and row identifiers `<th scope="row">`.

---

## 5. Text Scaling, Reflow & Reduced Motion (WCAG 1.4.4, 1.4.10; reduced motion is an enhanced target consistent with AAA 2.3.3)

- **200% Zoom & 320px Reflow**: All Web pages must remain readable and fully operable at `200%` browser text zoom and `320px` CSS viewport width without horizontal page scrolling, overlapping text, or clipped buttons. Essential two-dimensional content may use an accessible local scroll region. Test 320 CSS px reflow separately from 200% text resizing; test 400% browser zoom where applicable.
- **Reduced Motion**: Honor `@media (prefers-reduced-motion: reduce)` on Web and `MediaQuery.disableAnimations` in Flutter by setting transition/animation durations to `0ms` and replacing pulsing skeletons with static low-contrast placeholders.

---

## 6. Cognitive Clarity & Non-Color Redundancy

- **Never Color Alone (`WCAG 1.4.1`)**:
  - Status badges pair semantic color with a Lucide icon + explicit text label (`Officially Closed`, `Overdue`, `Blocked`).
  - Dual-role context badges (`AUDD-01`) pair dedicated neutral role-context styling with explicit `Auditor` or `Auditee` / `Process Owner` text labels.
  - Checklist evaluations pair distinct codes (`C`, `N`, `O`) with full labels (`Compliant`, `Nonconformance`, `Observation`).
  - Chart series pair distinct colors with direct labels, legend markers, and an accessible tabular alternative.
- **Contextual Help Popovers**: Place click/tap/keyboard-accessible help buttons beside complex workflow gates (`External QML Authorization`, `Independent Verifier`, `Physical-Original Verification`) written in concise, jargon-free sentences.

## 7. Verification scope

Target WCAG 2.2 AA; these design checks do not establish conformance. Verify focus not obscured by sticky chrome, accessible authentication, labels, error recovery, keyboard and screen-reader behavior, all applicable success criteria, and actual rendered color pairs. Enhanced focus-ring geometry and reduced-motion rules are project requirements beyond AA. Official standard: https://www.w3.org/TR/WCAG22/ .

## 7. Review scope and evidence

Check contrast against the actual adjacent background for each applicable state, including hover, pressed, focus, selected, badges, and overlays. Do not treat the contrast of a palette as a full accessibility audit. Test 200% text resizing independently of 320 CSS px reflow (including equivalent 400% zoom at a 1280 CSS px viewport); allow local scroll for essential two-dimensional content. Verify focus is not obscured by sticky headers or action bars. A static Figma review can assess visible contrast, spacing, geometry and reading-order intent; keyboard, screen-reader semantics, validation announcements and actual reflow require runtime checks. Record Pass, Fail, Not tested, or Not applicable with evidence for each check.
