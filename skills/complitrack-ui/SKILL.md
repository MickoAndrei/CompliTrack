---
name: complitrack-ui
description: Design, build, review, or audit production UI/UX, Figma mockups, Laravel Blade + Tailwind CSS views, and Flutter mobile screens for CompliTrack (USTP Internal Quality Audit support system). Use whenever creating or modifying CompliTrack interfaces, components, dashboards, forms, tables, workflows, design tokens, or accessibility states.
---

# CompliTrack UI/UX Design & Engineering Skill

Design and engineer a minimalist, WCAG 2.2 Level AA-targeted, content-first institutional workflow application for the **University of Science and Technology of Southern Philippines (USTP) Internal Quality Audit (IQA) Support System (CompliTrack)**.

Combine calm, low-noise visual presentation (inspired by ChatGPT and Claude) with structured enterprise navigation, task tracking, hierarchy, and document stewardship (inspired by Linear, Notion, and Google Drive)—without forcing screens into chat-application layouts or cloning any external product.

**Skill revision:** 2.0 — reviewed UI baseline and read-only coverage audit workflow (2026-12-01).

**Core Rule:** Remove unnecessary decoration, never necessary information, institutional safeguards, or functional controls.

---

## 1. Authority & Precedence Hierarchy

When designing or implementing any CompliTrack interface, resolve conflicts in this strict order:

1. **Latest verified functional requirements (V25 baseline: `CompliTrack-Core-Role-Functions-V25.xlsx`)**: Functional workflows (`SA-01`–`04`, `ATL-01`–`06`, `AU-01`–`06`, `AE-01`–`04`), navigation modules (`NAV-01`–`33`), screen inventory (`SCR-001`–`130`), authorization scopes, and confidentiality boundaries override any visual preference.
2. **Accessibility & Older-User Usability (`WCAG 2.2 Level AA`)**: Minimum `4.5:1` normal text contrast, `3:1` for qualifying large text and applicable UI/graphical contrast, `16px` default body text, enhanced `44px` web / `48dp` Flutter touch targets, visible keyboard focus indicators, and non-color status redundancy override aesthetic minimalism.
3. **Data Integrity & Conservative Default-Deny Governance**: Pending institutional confirmations (81 at V25) remain provisional; deny sensitive operations lacking verified authorization, but do not block otherwise authorized work solely because an unrelated policy is pending. Never fabricate operational health, compliance metrics, approval authorities, document codes, or retention rules.
4. **Visual Minimalism & Token Consistency**: Use centralized semantic tokens, the `4px` spatial scale, `Inter` typography, and `Lucide` outline icons across Figma, Laravel Blade + Tailwind CSS, and Flutter.

---

## 2. Target Platforms & Responsibility Workspaces

CompliTrack serves **one institutional account (`Person ID`) per person** with server-enforced, scoped responsibilities across three distinct platforms:

| Platform | Target Stack | Primary Role & Scope |
|---|---|---|
| **Web Desktop** | Laravel Blade + Tailwind CSS + JS + ONLYOFFICE + Socket.IO | Full administrative workflows, audit planning, coverage matrices, closed-door caucus deliberation, CAR registry, analytics, and controlled document stewardship (`NAV-01`–`NAV-29`). |
| **Web Mobile** | Responsive Laravel Blade + Tailwind CSS + JS (320–1023px compact layouts; wider desktop layouts as space allows) | Responsive adaptation of web workspaces with off-canvas drawer navigation, stacked sections, mobile-friendly tables, and full-screen modals (`NAV-01`–`NAV-29`). |
| **Native Mobile** | Flutter & Dart (Material 3) companion app | Task-oriented 4-tab navigation (`Home` `NAV-30`, `Tasks` `NAV-31`, `Documents` `NAV-32`, `More` `NAV-33`) focused on fieldwork checklists, camera scan/crop evidence capture, physical-original verification, CAR verification, corrective responses, and notifications. Excludes plan publication, report consolidation, official closure, and ICT admin (`DES-10`). |

### Authorized Responsibilities (Do Not Invent New Primary Login Roles)

- **Primary Workspaces**: `Super Admin` (ICT technical administration only; zero default confidential audit access), `ATL` (cluster-scoped Audit Team Leader), `Auditor` (assignment-scoped & COI-isolated), `Auditee` (default baseline for regular personnel).
- **Conditional Responsibilities (on existing account)**: `Process Owner` (`NAV-26`–`28`, unit/process stewardship), `Document Controller` (`NAV-29`, controlled register stewardship; pending `VAL-DC-01`).
- **Prohibited Primary Workspaces**: Never create separate QML, HRMO, Chancellor, or Auditor-in-Training primary login workspaces.

---

## 3. Essential Operating Rules

1. **Task-Appropriate Layouts & Adaptive Widths**: Use persistent/collapsible sidebars, wide data tables (`max-w-7xl` or fluid), split deliberation views, coverage matrices, and multi-column desktop forms (`max-w-4xl`) that collapse cleanly on mobile. Reserve narrow reading widths (`60–75ch`) for prose/SOP text—never restrict data-heavy screens to `768px`.
2. **Dominant Action Per Scope**: Establish one dominant primary CTA per task or functional section (`--accent` fill with `>= 4.5:1` contrast). Keep essential secondary actions discoverable on desktop and touchscreens—never hide essential controls exclusively behind hover triggers.
3. **Meaningful Hierarchy**: Use `1px` subtle borders (`--border-subtle`) for dividers, stronger grouping borders (`--border-strong`) for distinct sections, and `>= 3:1` control borders (`--border-control`) for form inputs. Avoid nested cards.
4. **Canonical Terminology (`TERM-01`–`TERM-14`)**:
   - Keep checklist execution codes (`C` Compliant, `N` Nonconformance, `O` Observation) strictly distinct from formal report findings (`NC` Nonconformity, `OFI` pending `VAL-QA-06`).
   - Use **`Officially Closed`** for CARs only after externally signed QA/QML closure evidence and official date are recorded—never upon Verifier pass or ATL endorsement alone.
   - Never hardcode `CET` or illustrative campus names; drive organizational units dynamically from Organizational Structure (`SA-02`).
5. **Contextual Help for Older & Non-Technical Users**: Place descriptive labels beside unfamiliar icons and click/tap/keyboard-accessible help triggers (`help-circle` / `info`) beside unfamiliar page titles, governance gates, and metrics.
6. **Honest System & Workflow States**: Display exact dates/timestamps (with optional relative hints), show `Not monitored` / `Not configured` when telemetry is absent, clearly label fictional demonstration data, and never imply an operation succeeded before server confirmation.
7. **Framework Inspection & Safe Evolution**: Always inspect installed Laravel, Tailwind CSS, Node/Socket.IO, ONLYOFFICE, and Flutter SDK versions before recommending APIs or packages. Avoid deprecated APIs, unnecessary dependencies, and unsolicited backend business-logic rewrites.

---

## 4. Reference Architecture (Progressive Disclosure)

Consult only the reference file(s) required for your current task before generating mockups, code, or reviews:

| Task / Domain | Reference File | What It Governs |
|---|---|---|
| Core philosophy & anti-patterns | `references/design-principles.md` | Replacing chat-app constraints, 8 design priorities, layout & container selection matrix |
| Colors, themes, radii, shadows | `references/design-tokens.md` | Light/dark semantic tokens, verified WCAG AA contrast ratios, Figma/CSS/Flutter token parity |
| Type scale, spacing, icons | `references/typography-and-spacing.md` | Inter type scale (`12px–30px`), `16px` body, `4px` spacing grid, Lucide icon sizing & alignment |
| UI building blocks | `references/component-library.md` | Anatomy, variants, 14 states, and accessibility for enterprise UI component patterns |
| Dashboards, charts & tables | `references/dashboard-and-tables.md` | Super Admin, ATL, and Personnel dashboards, chart rules, data table standards |
| Forms & multi-step lifecycles | `references/forms-and-workflows.md` | Adaptive forms, validation, unsaved guards, Audit Plan / Caucus / CAR / Import flows |
| Cross-platform layouts | `references/responsive-layouts.md` | Blueprints for 17 screen archetypes across Web Desktop, Web Mobile, and Native Mobile |
| Figma structure & annotations | `references/figma-organization.md` | Platform/responsibility canvas layout, Auto Layout, variables, external governance tags |
| WCAG 2.2 AA & older users | `references/accessibility.md` | Contrast, `44–48px` targets, focus management, screen readers, reflow, reduced motion |
| V25 requirements mapping | `references/requirements-traceability.md` | `NAV-01`–`33`, `SCR-001`–`130`, `TERM-01`–`14`, `VAL-*` / `VER-*` traceability |
| Institutional & security rules | `references/institutional-boundaries.md` | Role isolation, COI blocks, external QML approvals, disabled features, 19 workflow states |
| Web frontend implementation | `references/laravel-tailwind.md` | Laravel Blade components, Tailwind v4 `@theme` tokens, JS accessibility & Socket.IO patterns |
| Mobile app implementation | `references/flutter.md` | Flutter Material 3 `ThemeExtension`, 4-tab navigation, camera scan & encrypted temp drafts |
| Speed & low-spec optimization | `references/performance.md` | Pagination, virtualized lists, animation limits, Socket.IO & ONLYOFFICE efficiency |
| Pre-delivery quality gate | `references/ui-review-checklist.md` | verification checklist, Stark usage, and honest testing disclosure rules |

---

## 5. Incremental Execution & Pre-Completion Workflow

1. **Scope & Traceability Check**: Identify target **platform(s)**, **responsibility scope(s)**, and **`NAV-*` / `SCR-*` requirement IDs**.
2. **Progressive Reference Loading**: Read only the applicable `references/*.md` files for layout, tokens, components, institutional boundaries, and stack implementation.
3. **Incremental Delivery**: For multi-screen or multi-file tasks, maintain a visible progress checklist and save artifacts incrementally so work can resume cleanly without restarting.
4. **Quality & Honesty Verification**: Audit all text contrast, borders, focus rings, touch targets, and workflow states against `references/accessibility.md`, `references/institutional-boundaries.md`, and `references/ui-review-checklist.md`. Use Stark in Figma when available. Never claim automated accessibility or engineering tests (`VER-01`–`VER-08`) passed unless actually executed.

## 6. Working baseline safeguards

Before any Figma modifications, inspect current frames read-only, compare them with the latest verified screen inventory, and record coverage by platform; do not claim a frame exists or is compliant until inspected. Preserve existing pages/components and design intent unless instructed to redesign. Read institutional-boundaries.md and requirements-traceability.md for permission-sensitive work. If the workbook is unavailable, label traceability unverified and do not invent IDs. Use the uploaded V25 counts as historical baseline, not live completion. The code examples in this skill are illustrative until tested against installed versions; no runtime, institutional approval, or WCAG conformance is implied. Respect the user’s requested task scope; do not alter backend logic, design files or workbook without authorization.

## 7. Figma coverage audit mode (before redesign)

When asked to inspect or audit existing designs, do not write to Figma. Read `references/figma-organization.md`, `references/requirements-traceability.md` and `references/ui-review-checklist.md`. Compare the actual frame tree and representative rendered screens against the latest workbook, track coverage per platform, record evidence and distinguish visual inspection from prototype or runtime testing. An audit request does not authorize redesign. For a redesign request, make only the authorized changes, keep unaffected frames and components, and verify after each batch. If Figma access or the workbook is unavailable, report the limitation; never fabricate coverage, node IDs or completion. Prefer existing components and batch read operations to conserve tool calls.
