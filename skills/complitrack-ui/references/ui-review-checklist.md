# Pre-Delivery UI/UX Review & Verification Checklist

Run this review checklist before completing any CompliTrack screen, Figma frame, Blade view, or Flutter widget.

**Verification Honesty Rule**: Never claim that accessibility audits, browser tests, or V25 engineering verification suites (`VER-01`–`VER-08`) have passed unless those checks were actually executed. State clearly what was verified by inspection vs. what requires runtime/device testing.

---

## 1. Visual & Structural Consistency
- [ ] **Tokens Only**: Zero hardcoded hex colors, arbitrary pixel spacing (`mt-[13px]`), or ad-hoc shadows; all values reference semantic design tokens.
- [ ] **Task-Appropriate Layout**: Screen uses an enterprise layout suited to its workflow (dashboard, data table, split caucus view, multi-step wizard, document viewer)—not a chat-app layout.
- [ ] **Container Discipline**: No nested cards inside cards; clear distinction between `1px` `--border-subtle` dividers and `--border-strong` section boundaries.
- [ ] **Dominant Primary Action**: One clear primary CTA per task or functional section; secondary actions remain discoverable without hover-only hiding.

## 2. Requirements & Institutional Governance (`V25`)
- [ ] **Requirement Traceability**: Screen maps accurately to its V25 `NAV-01`–`33`, `SCR-001`–`130`, and Core Function (`SA-*`, `ATL-*`, `AU-*`, `AE-*`) specifications.
- [ ] **Canonical Terminology**: Uses `TERM-01`–`TERM-14` (`Super Admin`, `ATL`, `Auditor`, `Auditee`, `Process Owner`, `Document Controller`, `CAR`, `DPM`, `C/N/O` distinct from `NC`, `Officially Closed`).
- [ ] **Responsibility Boundaries**: Respects one account per person, server-side scope enforcement, COI isolation, and Super Admin exclusion from confidential audit content.
- [ ] **External Authorization Gates**: Models QML/QA approvals via external signed document attachment + parity verification—never in-app self-approval.
- [ ] **CAR Closure Accuracy**: Distinguishes `Verification Recommended` and `ATL Endorsed` from `Officially Closed` (which requires external QA/QML closure evidence and official date).
- [ ] **Disabled / Deferred Controls**: Google Workspace SSO, Redis and trainee participation are disabled by default; automated HR sync deferred; automatic disposal disabled; production wipe/reset routes absent or inaccessible, not merely hidden.
- [ ] **No Fabricated Data**: Zero invented metrics, compliance percentages, or fake service health; mockups clearly display `[FICTIONAL DEMO DATA]`.

## 3. Accessibility & Older-User Ergonomics (`WCAG 2.2 Level AA`)
- [ ] **Color Contrast**: Normal text `>= 4.5:1`, large text `>= 3.0:1`, input/control borders (`--border-control`) `>= 3.0:1`, and chart/status graphics `>= 3.0:1` in both Light and Dark modes.
- [ ] **Typography & Line Length**: Default body text is `16px`, `tabular-nums` is applied to codes/dates/numbers, and narrative prose does not exceed `75ch`.
- [ ] **Touch Targets & Spacing**: Interactive buttons, row actions, tabs, and controls meet `>= 44×44px` (Web) / `>= 48×48dp` (Flutter) with `>= 8px` spacing.
- [ ] **Keyboard & Focus Visibility**: Full keyboard operability, skip-to-main link, modal/drawer focus traps, and `2px` solid `--focus-ring` visible on focus.
- [ ] **Non-Color Redundancy**: Every status badge, dual-role badge (explicit responsibility labels, using neutral context tokens), checklist code, and chart series pairs color with icon/shape + text label.
- [ ] **Contextual Help**: Unfamiliar titles, metrics, and workflow gates include click/tap/keyboard-accessible help popovers (not hover-only).
- [ ] **Text Reflow & Reduced Motion**: Operable at `200%` zoom / `320px` width without horizontal page scroll (essential two-dimensional content may use local accessible scrolling); respects `prefers-reduced-motion` / `disableAnimations`.

## 4. States, Responsiveness, Performance & Figma
- [ ] **Complete Interface States**: Designs and handles `Default`, `Loading` (skeletons), `Empty`, `Validation/Error`, `Success` (post-server confirmation), `401 Session Expired`, `403 Access Denied`, and `COI/Hold Frozen` states.
- [ ] **Document Confidentiality & Physical Option**: Supports authorized read-only references and separates Auditee presentation from Auditor/verifier physical-original verification. No compulsory restricted scans; deny lost scope even for reads.
- [ ] **Cross-Platform Parity**: Properly adapted for Web Desktop (`1440×900`), Web Mobile (`390×844`), and Native Mobile Flutter (`Home`, `Tasks`, `Documents`, `More` within `DES-10` boundaries).
- [ ] **Performance & API Hygiene**: Server-side pagination, virtualized mobile lists, no deprecated Laravel/Flutter APIs, and no exposed secrets/tokens.
- [ ] **Figma Organization (if applicable)**: Organized by Platform -> Responsibility -> Horizontal main screens / Vertical subscreens / Adjacent modals & states, with Auto Layout, Variables, and external `[PROVISIONAL]` / `[EXTERNAL AUTHORITY]` annotations.

---

## 5. Complementary Verification Tools

- **Figma**: Run the **Stark** plugin (Contrast Checker, Vision Simulator, Touch Targets, Focus Order) across both `Light` and `Dark` variable modes.
- **Web (Laravel Blade)**: Run **axe DevTools** / **Lighthouse Accessibility**, keyboard-only tab walkthroughs, and `200%` browser zoom checks.
- **Flutter**: Enable Flutter's **Semantics Debugger** (`showSemanticsDebugger: true`) and test with **TalkBack** (Android) / **VoiceOver** (iOS) at large system font scales.

## 6. Additional readiness checks

- [ ] Scope revocation preserves unrelated authorized access; offline limitations and reconnect reauthorization are documented.
- [ ] No ordinary UI production switchover, break-glass or reset action; status/guidance only.
- [ ] Review overdue is not treated as automatic grant expiry.
- [ ] Actual screen-level token use, role-context labels and hover/pressed contrast checked.
- [ ] Record platform-specific coverage as Not inspected / Existing / Partial / Missing based on read-only inspection before redesign.
- [ ] Distinguish inspected, tested, pending and not applicable. Confirm actual framework compatibility, accessibility and runtime behavior separately.

## 7. Coverage audit output gate

- [ ] Record the actual workbook version and Figma file inspected.
- [ ] Match each applicable screen by platform, responsibility and source SCR/NAV; identify unmapped/duplicate frames without editing them.
- [ ] Record coverage and proposed design action separately; include actual node evidence or mark Not inspected.
- [ ] Separate visible design inspection from runtime accessibility, prototype interaction, institutional confirmation and engineering verification.
- [ ] Preserve source files and unapproved scope; report incomplete inspection explicitly.
