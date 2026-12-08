# CompliTrack Mobile Modernization — UI Skill Reconciliation

## 1. Context & Purpose
The repository-level CompliTrack UI/UX engineering skill (`skills/complitrack-ui/SKILL.md`) targets V25 institutional requirements and conceptualizes the native mobile app as a restricted "task-oriented native mobile companion application" with 4-tab navigation (`Home`, `Tasks`, `Documents`, `More`). 

However, the CompliTrack Mobile Complete Incremental Modernization project requires a comprehensive institutional mobile application achieving functional and visual parity with the web development version (running on the `Development` branch), moving away from excessive minimalism and toward robust web design consistency across Super Admin, ATL, Auditor, and Auditee roles.

This reconciliation document identifies all conflicts between the UI skill's companion restriction and the comprehensive modernization scope, proposing specific skill revisions without creating a competing design system.

---

## 2. Identified Conflicts & Proposed Resolutions

| Conflict Area | UI Skill Companion Scope (V25) | Comprehensive Modernization Scope | Source Reference | Proposed Skill Revision & Resolution |
| :--- | :--- | :--- | :--- | :--- |
| **Mobile App Scope & Navigation** | Restricted 4-tab companion (`Home`, `Tasks`, `Documents`, `More`), excluding Super Admin and ATL management. | Comprehensive multi-role institutional mobile app with navigation drawer and full dashboard/workspace parity. | `skills/complitrack-ui/SKILL.md` (DES-10), `NAV-30`–`33` | **Revision**: Expand native mobile scope to support authorized multi-role workspaces (Super Admin, ATL, Auditor, Auditee) accessible via an institutional navigation drawer while retaining web-link fallbacks for heavy administrative console tasks. |
| **Navigation Structure** | 4-tab bottom navigation (`NAV-30`–`33`). | Institutional navigation drawer matching web portal header and sidebar structure. | `skills/complitrack-ui/SKILL.md`, web `sidebar.blade.php` | **Revision**: Adopt the institutional navigation drawer as the primary navigation model across all mobile roles to ensure seamless cross-platform mental models. |
| **Super Admin & ATL Accessibility** | Super Admin and ATL workflows restricted to web desktop (`SA-01`–`04`, `ATL-01`–`06`). | Mobile access to Super Admin dashboard metrics, health monitors, user summaries, and ATL audit review queues. | Web routes (`api.php`), user requirements | **Revision**: Permit read-heavy management metrics, health monitors, and review queues on mobile while enforcing strict server-side authorization (`EnsureUserIsActive`, `role:0,1`). |
| **Typography Scaling** | Enforces `Inter` typography across all platforms. | Institutional branding specifies `Poppins` for headings and `Instrument Sans` for body text, matching web and Figma V2 redesign. | Web CSS (`portal-typography.css`), Figma V2 | **Revision**: Reconcile typography tokens: use `Poppins` for headings and `Instrument Sans` / `Inter` as mutually compatible institutional sans-serif fonts, maintaining readability and WCAG AA standards. |
| **Semantic Tokens & Branding** | Provisional USTP Navy (`#1B4965`) and general tokens in skill references. | Official USTP Navy (`#00205B`) and USTP Gold (`#FFC72C`) with institutional background (`#F5F7FA`) and primary text (`#0F172A`). | Web CSS, Figma V2, Project Brief | **Revision**: Standardize design tokens across web and mobile to use official USTP Navy (`#00205B`) and USTP Gold (`#FFC72C`). |
| **External QML/QA Authorization** | Captured via web uploads and reference metadata. | Same authorization rules must apply to mobile evidence uploads and audit plan submissions. | `institutional-boundaries.md` | **Resolution**: Enforce identical server-side validation; mobile UI captures reference metadata without bypassing external sign-off requirements. |
| **CAR Verification & Closure** | Three-stage separation (`cars.verify`, `cars.close`), strictly web-monitored. | Mobile CAR register review and authorized verification/closure where permissions permit. | `CAR-01`–`15`, web controllers | **Resolution**: Enforce server-side role permission checks (`cars.verify`, `cars.close`) on mobile actions; restrict closure strictly to authorized records. |
| **Confidentiality & COI** | Strict server-side boundaries; auditor home-unit isolation (`QMS-16`). | Same rules enforced on mobile data fetching and workspace filtering. | `institutional-boundaries.md` | **Resolution**: Never rely on client-side filtering; mobile repositories mirror backend scope and COI restrictions. |
| **Offline Storage & Reauthorization** | Encrypted app-private temporary drafts only; strict sync rules on reconnect. | Maintained: offline drafts restricted to encrypted storage with reauthorization checks. | `flutter.md` | **Resolution**: Retain encrypted local draft storage with mandatory session reauthorization upon network reconnection. |

---

## 3. Summary of Skill Revisions
The repository-level UI skill (`skills/complitrack-ui/SKILL.md`) is hereby updated and reconciled for this project to support the comprehensive institutional mobile modernization on the `Development` branch, maintaining uncompromised institutional security, accessibility (WCAG 2.2 AA), and design token parity.
