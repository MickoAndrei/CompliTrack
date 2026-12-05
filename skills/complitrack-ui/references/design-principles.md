# Design Principles & Institutional Architecture

## 1. Core Design Philosophy

CompliTrack is a **minimalist, accessible, content-first institutional workflow application** supporting Internal Quality Audits (IQA) across the University of Science and Technology of Southern Philippines (USTP).

It blends:
- **Calm Visual Presentation (ChatGPT & Claude inspiration)**: Uncluttered surfaces, high-legibility `Inter` typography, restrained shadows, and quiet chrome that reduces cognitive fatigue during long audit reviews.
- **Structured Task & Workflow Clarity (Linear inspiration)**: Crisp status lifecycles, keyboard-efficient navigation, explicit ownership badges, and exception-driven action queues.
- **Structured Information Hierarchy (Notion inspiration)**: Clear section headings, scannable metadata strips, and deliberate separation between summary headers and dense operational records.
- **Familiar Document & Folder Stewardship (Google Drive inspiration)**: Predictable cycle/campus/unit document trees, clear version/effectivity metadata, and unmistakable read-only vs. working-copy indicators.

**Anti-Cloning Rule:** Never mimic consumer chat interfaces, floating message composers, or proprietary third-party chrome. Every screen must reflect USTP's institutional governance and audit accountability.

---

## 2. Prioritized Design Hierarchy

When design constraints compete, resolve tradeoffs in this exact order:

1. **Usability**: Faculty, administrative staff, and older personnel must immediately recognize where they are, what capacity they are acting in (`Auditor` vs. `Auditee` vs. `Process Owner`), and what action is expected next.
2. **Accessibility**: Full compliance with WCAG 2.2 Level AA, prioritizing legible `16px` body text, high contrast, generous touch targets (`44–48px`), visible focus rings, and non-color status cues.
3. **Information Clarity**: Official identifiers (`CAR No.`, `DPM code`, `Cycle`, `Unit`), exact dates, and workflow states must never be hidden behind hover gestures or cryptic icons.
4. **Functional Completeness**: Every required control, validation rule, external authorization attachment, and audit trail defined in the V25 requirements must be present and operable.
5. **Consistency**: Identical semantic tokens, component anatomy, terminology (`TERM-01`–`14`), and action placements across all 33 navigation modules (`NAV-01`–`33`).
6. **Visual Simplicity**: Eliminate decorative gradients, drop-shadow clutter, redundant borders, and ornamental illustrations that compete with audit records.
7. **Responsive Behavior**: Purpose-built layouts for Web Desktop, Web Mobile, and Native Mobile (Flutter) rather than naive viewport shrinking.
8. **Performance**: Fast rendering and low memory/CPU overhead on older office PCs and mid-range Android devices.

---

## 3. Enterprise Layout & Interaction Standards

Apply these foundational rules across every CompliTrack screen:

| Domain | CompliTrack Enterprise Standard | Rationale |
|---|---|---|
| **Screen Archetypes** | Use task-appropriate institutional layouts (dashboards, registries, split caucus views, step wizards, document viewers). | Audit planning, CAR logs, and user directories are structured transactional workflows, not chat streams. |
| **Content Widths** | Use adaptive widths: wide/fluid (`max-w-7xl` or `100%`) for data tables & coverage matrices; `max-w-4xl` for multi-column forms; `60–75ch` for reading panes. | Squeezing 14-column CAR logs or Unit × DPM matrices into `768px` causes severe horizontal truncation. |
| **Action Hierarchy** | Establish **one dominant primary action per task or functional section**, supported by clearly labeled secondary actions. | Complex workspaces (e.g., Audit Plan detail or CAR detail) require distinct section actions (e.g., `Export Draft` vs. `Attach QML Authorization`). |
| **Borders & Grouping** | Use meaningful `1px` subtle borders (`--border-subtle`) for dividers, stronger borders (`--border-strong`) for section grouping, and `>= 3:1` borders (`--border-control`) on inputs. | Older and low-vision users rely on clear spatial boundaries to distinguish interactive controls from static text. |
| **Control Discoverability** | Keep essential row and card actions visible and discoverable on both desktop and touchscreens (or inside an explicit, labeled `Actions` button). | Hover-only controls are invisible on touch devices and inaccessible to keyboard-only and older users. |
| **Typography Scale** | Use a structured, accessible 7-step type scale (`12px` to `30px`) with `16px` default body text. | Enterprise dashboards, tables, badges, and forms require finer typographic hierarchy than prose alone. |
| **Form Columns** | Use logical multi-column desktop grids (2–3 columns for related short fields like codes/dates) that collapse cleanly to 1 column on mobile. | Single-column forms for 15+ fields force excessive scrolling on desktop monitors. |
| **Error Feedback** | Match error severity to UI treatment: inline field errors, form summary banners, persistent page alerts, and confirmation dialogs. | Critical failures (e.g., COI conflict, parity mismatch, revoked session) must never be quiet muted text. |
| **Timestamps** | Display exact institutional dates/timestamps (`Dec 01, 2026 · 09:30 AM` or `2026-12-01`) with optional relative context. | Audit logs, CAR target dates, and official QML authorization dates require legal precision. |
| **Authoring Areas** | Use contextual forms, sticky form action bars, and dedicated composers only where text authoring occurs (e.g., Report Composer, CAR Part 2). | Floating bottom bars obstruct table pagination and action rows on administrative screens. |
| **Interactive Targets** | Enforce `44×44px` minimum interactive hit targets (`48×48dp` on Flutter) with `>= 8px` spacing between adjacent controls. | Protects motor-impaired and older users from mis-taps on dense toolbars. |

---

## 4. Container & Layout Selection Matrix

Do **not** wrap every screen or element inside a bordered card. Choose the container pattern that matches the data structure:

| Information Pattern | Recommended Container | Avoid |
|---|---|---|
| **KPI summary strip (3–5 metrics)** | Lightweight metric tiles in a horizontal CSS Grid (`1px` subtle border, `--surface` fill) | Heavy drop shadows or multi-color gradient backgrounds |
| **Multi-record operational lists (CARs, Users, Logs, Plans)** | Full-width structured Data Table (`--surface` container, sticky `<thead>`, subtle row dividers) | Wrapping each table row in an individual rounded card on desktop |
| **Detailed form or workflow step** | Clean `--surface` section panels separated by `24px` vertical gap or `1px` dividers, with logical fieldsets | Nested cards inside cards (`card > card > card`) |
| **Side-by-side comparison (Caucus original vs. finalized report, or Document + Metadata)** | Split-pane layout (`60% / 40%` or `50% / 50%` on desktop, stacked tabs on mobile) | Opening two separate browser windows or hiding comparison data |
| **Quick inspection or single-record action (Alert details, Assign Verifier)** | Slide-over Drawer (`480px–560px`) or centered Modal (`max-w-lg` / `max-w-2xl`) | Navigating away from a filtered table and losing scroll/filter state |
| **Long SOP guidance, audit narrative, or Help articles** | Constrained reading column (`max-w-[72ch]`) with clear `<h2>` / `<h3>` headings | Full-bleed `1400px` wide paragraphs that strain eye tracking |
