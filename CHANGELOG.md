# Changelog

All notable changes to CompliTrack are documented here.

## [Unreleased] - 2026-12-14

### Added

- Audit team leads can select a DPM for each session, enter objectives and scope as bullet lists, scan or preview supporting documents, and save a draft before leaving an edited plan.
- Audit team leads can record review decisions on mobile and inspect previous evaluations in the history timeline.
- Auditors can preview attached files from the checklist without recording a review. They also receive a notification when the auditee acknowledges CAR Part 1.
- Mobile CAR details share a summary, next action, horizontal tabs, evidence previews and status history across ATL, Auditor and Auditee accounts. Auditees can acknowledge Part 1, submit or revise plans and attach evidence after approval.
- Auditees can respond to evidence requests and combine multiple scanned pages into one named PDF.

- The mobile CAR API now returns the assigned auditee’s workflow stage, a summary using the register’s labels, and a timeline with recorded names, remarks and verification history.
- Audit plan notifications include the submitted plan ID. The mobile client can send authorization evidence and publication requests for a specific plan version.

### Changed

- Mobile lists reuse data within the signed-in session. Supported endpoints send only changed rows and identify removed records.
- Review evidence updates the file count and request status when a submission arrives. A 20-second fallback checks the audit version before reloading files.
- Plan, assignment and review histories use a shared timeline design. Confirmation dialogs across mobile roles blur the background.
- All four mobile roles now keep the header fixed while tab content slides with the navigation indicator. Reduced motion disables the transition.
- Visible mobile screens refresh on live updates and periodic checks. The Auditee dashboard shares its summary calculations with the web portal.

- Updated the mobile landing and login layouts for small screens. Local preview tabs keep separate sign-in sessions so different roles can be tested side by side.
- Batched evidence lookups for the audit plan register and extended the mobile request timeout for larger plans.
- Allowed camera access for the local Flutter preview and added clearer messages for system health and connection errors.

### Fixed

- Web and mobile checklists block submission while a linked CAR is proposed or awaiting closure. The server enforces the same rule.
- CAR action plan review and verification open full screen so the navigation bar no longer covers the submit button.
- Plan and evidence forms flag incomplete fields directly. The local PHP server accepts multipart uploads up to the 20 MB file limit.
- Evidence uploads for a finding can use its recorded audit criterion even when it falls outside the standard checklist options.
- A delayed socket connection can no longer reconnect a previous session after sign-out.

## [Unreleased] - 2026-12-13

### Added

- Super Admins can select All Users or All ATL Admins under All Departments/Offices. All Users includes active accounts across all four roles except the sender. Broadcast confirmations distinguish inbox recipients from phone alerts queued.
- Added mobile workspaces for audit plans, audit reviews, corrective actions, reports, users, QMS documents and role-specific help. Auditors can preview DPMs and evidence, record evaluations and follow up on corrective actions.
- System Settings shows the installed app version and build number. GitHub Actions uses the release version and APK workflow run number for Android builds.

### Changed

- Updated the ATL Admin and Auditor dashboards, navigation, filters, scrolling, profiles and notification views. Added CompliTrack launcher icons and an Android notification icon.
- Android alerts now show the event title and a short preview. Switching accounts refreshes the phone registration and clears previous alerts.
- CompliTrack startup and shutdown now manage the push queue worker, including during database switches.

### Fixed

- Login and password reset forms now validate missing input before submitting.
- The APK workflow now generates the missing Android Firebase client configuration from tracked project settings. Consolidated duplicate APK builds.

## [Unreleased] - 2026-12-12

### Added

- Android users can receive Firebase Cloud Messaging push notifications for new CompliTrack inbox activity, including evidence requests and admin broadcasts. Alerts keep audit details inside CompliTrack and open the signed-in recipient’s inbox.
- Added Android push registration and retry status in System Settings. Device registration is tied to the signed-in account and removed on sign-out.

### Fixed

- Structured broadcasts now queue pushes for newly created notifications. Retrying a broadcast does not queue a duplicate push.

## [Unreleased] - 2026-12-11

### Changed

- Set the password reset minimum to eight characters in the web and Flutter forms and in the server validation.
- Compacted the Auditor Corrective Actions list. Search and filters sit at the top with the summary note directly underneath. Shorter rows and compact pagination make room for more records.

- Refined the web audit plan, schedule, review queue, and role dashboards with denser tables, clearer actions, and responsive filters and pagination.
- Added an approval step for new corrective action reports (CARs). The auditor drafts Part 1, the Audit Team Leader classifies and issues it, and the assigned auditee acknowledges receipt before submitting a corrective action response.
- Updated audit workspaces, evidence requests, CAR history, and results details. Auditors can see the DPM revisions pinned to each assignment and attach immediate-correction evidence before plan approval.

- Updated the Flutter Super Admin dashboard with a fixed title, compact metrics, a database overview, and current service health. Added a pill navigation bar with a More menu and shared CompliTrack branding with an unread notification badge.
- Reworked mobile User Management and Organizational Registry into searchable, sortable tables with filters and pagination. Expanded user details and replaced Add Department with organization registration.
- Compacted Document Storage, Roles & Permissions, and Notifications. Linked storage Help directly to Help & Standards and aligned the mobile broadcast form and review step with the web announcement workflow.

### Fixed

- Kept legacy account activation links working, added a branded recovery page for unavailable invitations, and allowed administrators to resend activation links while setup is pending.
- Fixed how the Auditee dashboard and My Audit Results select, count, sort, and display scoped findings and linked CARs. Audit evidence notifications now open the relevant corrective action record when one exists.
- Fixed notification loading and kept broadcast forms scrollable without an animated scrollbar. Kept growth chart labels inside their card.

## [Unreleased] - 2026-12-05

### Added

- Added an IQA cluster registry, cluster membership history, cluster-based campus coverage, and supporting account, scope, and eligibility controls. Institutional governance enforcement is deferred by default; see `docs/ORGANIZATION_GOVERNANCE_DEFERRAL.md`.
- Added multi-campus audit-plan preparation, a plan-specific audit team and secretary, and a daily schedule with audit sessions, meetings, automatic lunch, and printable tables. Schedule selectors offer hourly times from 8:00 AM to 4:00 PM and preserve existing saved times.
- Added reusable filter popovers, compact table controls, contextual row menus, and responsive coverage for organization, user, activity-log, and audit-plan screens.

### Changed

- Refined the organization hierarchy and account affiliation controls, including campus and college selection, campus-level cluster relationships, and department / office units.
- Improved audit-plan editing with numbered objectives and scope items, covered-unit selection, IQA number and title, single-auditor session selection from the current plan team, and clearer date and status display.
- Updated the Super Admin dashboard and user management, including compact KPI cards, sticky table controls, and account setup feedback.
- Removed the standalone audit-assignment management page; plan scheduling and existing assigned-audit workflows remain separate from authorization and publication.

### Fixed

- Prevented long audit-plan statuses from overlapping row actions and avoided repeating the secretary on every daily schedule.
- Improved handling of account setup delivery, archive storage failures, organization changes, and assignment coverage while preserving existing records.

### Current limitation

- Submitted schema-2 audit plans can record external authorization evidence, but evidence verification and publication remain unavailable until an institutional verification procedure is established. Recording evidence does not activate assignments.

## [Unreleased] - 2026-11-26

### Fixed

- Fixed **Clear all** for Super Admin, Admin, Auditor, and Auditee accounts. Read and unread notifications now stay cleared from the bell and inbox after a refresh. The Auditee dashboard also removes cleared notifications from Recent Activity immediately.

## [Unreleased] - 2026-11-24

### Added

- Added Super Admin controls for switching between local and remote MongoDB targets, with connection checks, restart handling, and maintenance documentation.
- Added document scanning to mobile evidence uploads, along with mobile directory and corrective-action improvements.
- Added shared page-size controls and table sorting, with browser, backend, mobile, and database-switch regression coverage.

### Changed

- Refined Audit Assignments and Corrective Action Monitoring with clearer numeric date formats, compact tables and summary cards, updated pagination, and sticky register controls and column headings.
- Matched audit review and corrective-action detail tabs to the System Activity Logs style, and reduced spacing in ATL department and user tables.
- Added a shared Profile and Logout menu to the portal header, removed the Auditee sidebar Profile link, and aligned profile role and responsibility details.
- Refined the Super Admin and ATL dashboards, audit-plan screens, user management, and mobile department management.

### Fixed

- Corrected the profile photo camera control for Auditor and Auditee accounts and improved the layout of long responsibility labels.
- Improved audit workflow and QMS archive handling, mobile corrective-action data fetching, and logout across database targets.
- Updated database-switch restart and connection handling, tunnel assets, and user pagination behavior.

## [Unreleased] - 2026-11-18

### Added

- Added annual IQA reports with year/plan filters, authorized CET department and Office of the Dean coverage, downloaded CSV exports, and printable reports. Checklist C/N/O, compliance denominators, outstanding evidence, CAR monitoring, and legacy records remain distinct.
- Added controlled audit-plan document classification and meaningful independence-procedure validation while preserving approved legacy assignments and histories.
- Added isolated route and browser regressions for evidence readiness, audit submission/revision/acceptance, configurable CAR authority, report contents, spreadsheet-formula protection, history timestamps, and folder keyboard accessibility.

### Changed

- Distinguished audit lifecycle, checklist readiness, evidence-response review, and CAR status labels across web and mobile views.
- Standardized history timestamps in Asia/Manila with seconds and PST/UTC+08:00 labels, preserving UTC storage, historical instants, and date-only deadlines.
- Clarified independent Auditor and Department Head QMS scope without granting unassigned audit or unshared evidence access.
- Documented walkthrough findings, fixes, validation results, fixture boundaries, and remaining institutional decisions in `docs/WALKTHROUGH_FIXES.md`.

### Fixed

- Removed timestamp-derived Awaiting Verification labels: evidence uploads and references no longer imply a CAR state transition or closure. Verification and closure still require configured permissions, assignment, and department authorization.
- Blocked server-side audit submission while requests or their latest evidence responses remain unreviewed, retaining readiness and stale-version checks, editing locks, and original findings through ATL acceptance and CAR closure.
- Corrected the Auditee result modal and related evidence/activity histories that bypassed the shared timezone formatter.
- Removed application navigation and sidebar spacing from printed annual reports, retained the selected plan, and fitted all report columns.
- Improved document/folder detail loading, retries, stale-response handling, authorized access choices, and responsive presentation. Corrected department-folder menu Escape handling and focus return; browser accessibility checks confirmed existing action names.

### Validation

- Backend: 225 tests, 3,805 assertions, zero failures; one opt-in performance benchmark skipped. Resolved the prior UserManagement scope-test disagreement against documented policy without changing production authorization.
- JavaScript: 47 tests passed. Isolated Edge checks verified downloaded CSV contents, printed PDF output, auditee modal timestamps, and folder keyboard behavior across all four portal wrappers. Production build and Blade compilation passed.

## [Unreleased] - 2026-11-16

### Added

- Added a formal CAR register with recorded CAR numbers, scoped summary counts, searchable legacy records, and a printable fourteen-column CAR log.
- Added explicit `cars.verify` and `cars.close` role permissions, managed through Super Admin with password confirmation and permission history. Existing roles receive no automatic grants.

### Changed

- Removed the Department Secretary position from USTP user management, department listings, access rules, and development fixtures. Existing accounts migrate to Faculty / Staff while retaining their IDs, documents, and audit history.

- Redesigned the Admin dashboard, Audit Reviews queue, and Corrective Action Monitoring with scoped metrics, filters, responsive tables, and detailed review dialogs.
- Improved audit reviews with persisted submission dates, revision comparisons, evidence previews, and confirmation flows for accepting results or returning them for revision.
- Standardized Super Admin User Management popup headers in USTP blue, improved text contrast and section indentation, and reused gold-accented notes. Added a red Deactivate button and clearer action labels.
- Added assignment tooltips to user positions and truncated long email addresses with full-address tooltips.

### Fixed

- Kept User Management page scrolling below the header and popup scrolling inside rounded cards, with fixed popup headers and footers and background scrolling blocked while dialogs are open.
- Required assigned Auditors to hold both explicit CAR permissions before verification and closure; Admin monitoring remains read-only and existing ownership and department checks still apply.

## [Unreleased] - 2026-11-14

### Added

- Added searchable, role-specific help centers for Super Admin, Admin, Auditor, and Auditee users.
- Added audit-plan approval and return workflows with explicit `audit_plans.approve` permission management, decision history, and approved-plan checks for audit assignments.
- Added separate browser-tab sessions so signing in or out in one tab does not replace another tab's account.
- Added ONLYOFFICE document editing and read-only previews with signed sessions, authorized file access, save callbacks, comparison support, Document Server startup tooling, and a health-check command.
- Added user-managed QMS subfolders with create, rename, move, and confirmed empty-folder deletion, plus campus references and authorized audit-plan archiving.
- Added regression coverage for audit-plan authorization, tab sessions, document editing, folder access, notifications, and responsive audit interfaces.

### Changed

- Refined audit assignments, My Assigned Audits, the Auditor workspace, and corrective-action views with scoped filters, clearer evaluations, evidence handling, and recorded workflow history.
- Redesigned the QMS document browser and previews while preserving existing organizational roots, document records, and encrypted files.
- Updated notification inboxes, activity logs, directory summaries, and shared portal headers for consistent role-aware presentation.
- Documented audit workflows, document editing, folder management, tab sessions, and notification behavior in `docs/`.

### Fixed

- Tightened QMS folder, document, and editor authorization using explicit organizational responsibilities and document visibility, with live access checks for editor sessions.
- Corrected audit assignment and plan eligibility handling, preserved authorized user assignments, and improved document-preview behavior across the role portals.

## [Unreleased] - 2026-11-12

### Added

- Added database-backed profile-image storage and a migration command for existing profile images, with web and mobile regression coverage.
- Added technical documentation in `DOCUMENTATION.md` and documented profile-image storage.

### Changed

- Updated web and mobile profile-image retrieval, upload handling, and avatar caching to use database-backed images.
- Reorganized the README and refreshed application icons and repository ignore rules.

## [Unreleased] - 2026-11-11

### Added

- Added performance measurement tools and reports for the Users API, browser loading, MongoDB indexes, static assets, and PHP OPcache.
- Added a backup-first maintenance script and fresh-database definition for the user-name sorting index.
- Added locally hosted fonts, an explicit Lucide icon registry, and regression coverage for frontend loading, tunnel assets, profile routes, and notification badges.

### Changed

- Batched Users API relationship lookups and summary counts, reused pagination totals, and added a separate authorized filter-options endpoint with page-local freshness handling.
- Split page-specific JavaScript into lazy-loaded modules, deferred notification polling until primary content settles, and coalesced identical in-flight notification reads.
- Served hashed build assets and local fonts through the development proxy with compression, immutable caching, ETags, and HEAD support.
- Enabled OPcache by default for development startup with timestamp checks, and kept local Vite HMR available while ngrok uses compiled assets.
- Moved implementation and investigation reports into `docs/` and linked the performance reports from the README.

### Fixed

- Corrected static asset routing that could return empty CSS or JavaScript responses, and ensured delayed modules initialize after document readiness.
- Cancelled obsolete user searches and notification requests, cleared sensitive page state on exit, and reauthorized pages restored from the back/forward cache.
- Redirected authenticated login visits and the shared profile URL to the appropriate role portal, with role-specific profile links and access checks.
- Included unread recent activity in the Super Admin bell badge, made Read all handle activity-only items, and kept cleared activity dismissed during polling.
- Refreshed header unread counts immediately after notifications are marked read on the notifications page, with badge checks across all four roles at desktop and mobile widths.

## [Unreleased] - 2026-11-09

### Added

- Added CET QMS Archives with authorized department and college folders, document categories, version history, controlled audit sharing, and digital-reference and physical-original records.
- Added backup-first MongoDB migration, mock DOCX import, verification tools, and idempotent development scenarios that reuse the existing Admin/Audit Team Leader and equivalent accounts without changing their credentials.
- Added a corrective-action timeline using recorded status and submission history, including revision cycles, current actions, authorized closure, and animated gold checks for completed steps.
- Added stacked evidence previews for PDF, images, and formatted Word documents, preserving tables, images, headings, and page breaks without replacing the audit-result popup.
- Added a local development proxy and ngrok setup instructions for the web and realtime services.

### Changed

- Redesigned Auditee evidence requests with responsive cards, actual summary counts, search, status filters, and request-detail popups while retaining corrective-evidence workflows.
- Kept corrective uploads inside Audit Result Details and made dashboard actions open the appropriate tab directly.
- Updated profile forms, password-change handling, and responsive profile styling.
- Added browser, view, workflow, and MongoDB authorization regression coverage for the archive and evidence interfaces.

### Fixed

- Restricted archive browsing, downloads, evidence sharing, and organizational summaries to authorized records; private auditor drafts and restricted documents remain protected.
- Preserved existing MongoDB identifiers, organizational relationships, stored CAR statuses, and the distinction between the Admin/Audit Team Leader and Cluster Head responsibilities.
- Corrected Auditee View actions, hover styling, nested-popup focus and cleanup, and mobile evidence-preview sizing.

### Removed

- Removed the separate Auditee finding-details page in favor of the existing Audit Result Details popup.

## [Unreleased] - 2026-11-06

### Added

- Added Admin audit assignments and an Auditor workspace with checklist preparation, evidence reviews, N/C/O evaluations, findings, interviews, submission, and reviewer acceptance or return for revision.
- Added scoped Auditor dashboard metrics, assignment previews, progress, and audit-history activity alongside existing checks and corrective actions.
- Added Auditee evidence requests, private response drafts, submitted references and files, physical-original availability, auditor feedback, and explicitly shared accepted result summaries.
- Added Auditee result details with tabs, in-place filtering and pagination, loading states, and a result dialog with contextual evidence actions.
- Added MongoDB audit assignment, evidence-request lookup, notification deduplication, and pending-dispatch indexes, with guarded backup-first maintenance and inspection scripts.
- Added isolated MongoDB workflow and access-control coverage, real Socket.IO notification transport tests, and Auditee dashboard, results, and password-reset regression tests.

### Changed

- Refreshed mobile Super Admin and Admin management screens, system logs, settings, profile editing, profile-photo dialogs, role badges, and shared navigation styling.
- Updated Auditee dashboards, archives, notifications, evidence forms, and help pages to use scoped records and actionable workflow states.
- Replaced change-stream-dependent notification delivery with polling of persisted notifications, expiring worker leases, recipient-specific Socket.IO rooms, and stable event identifiers. Standalone MongoDB no longer requires change-stream support.
- Added deduplicated notifications for audit assignment, submission, review decisions, standalone check creation, and corrective-action status changes; web notification lists refresh while visible and mobile clients suppress replayed event IDs.
- Updated realtime configuration to prefer the root application's MongoDB and JWT settings, with service-file fallback and explicit process overrides.
- Required saved evidence reviews before checklist evaluation and verification remarks before corrective-action closure; physical signature outcomes remain separate from N/C/O results, and checklist findings do not automatically create corrective actions.

### Fixed

- Corrected string/ObjectId comparisons in department scoping, audit assignment selectors, notification ownership, archive access, corrective upload links, and atomic corrective-action transitions.
- Added duplicate-assignment protection, stale-update conflict checks, and submitted or accepted audit editing restrictions.
- Strengthened evidence-upload authorization and DOCX content validation, and blocked corrective uploads for closed corrective actions.
- Corrected the demo IT department's college value to CET while preserving existing relationships.
- Corrected password-reset links copied with HTML-escaped query parameters, redirected incomplete links to request a replacement, and preserved current link values after validation errors.
- Fixed realtime startup's package path, removed the hard-coded replica-set name, corrected the MongoDB change-stream diagnostic, and enforced JWT expiry on connected sockets.
- Corrected mobile local-development API connectivity and adjusted Sanctum authentication handling.

### Removed

- Removed Firebase Admin, Flutter Firebase dependencies, unused messaging services, device-token handling, and obsolete configuration and settings. Persisted in-app notifications and foreground Socket.IO delivery remain supported; closed-app OS push is no longer supported.

## [Unreleased] - 2026-11-04

### Added

- Added a protected MongoDB health endpoint and live database statistics for the Super Admin dashboard.

### Changed

- Configured Laravel services to use MongoDB and updated the startup script to migrate and seed each configured database target once.
- Updated mobile system health checks to use the authenticated API, and refreshed notification lists and unread counts every 30 seconds.
- Refined the Super Admin user-growth trend and removed the dashboard offline banner.

### Fixed

- Updated the logout-all command to clear sessions stored in MongoDB.

## [Unreleased] - 2026-11-02

### Added

- Added MongoDB-backed authentication support for the Laravel web app, including environment and database configuration for MongoDB-backed user storage.
- Added role-based web portal routing for Super Admin, Admin, Auditor, and Auditee users, plus password reset and profile update flows.

### Changed

- Updated the app configuration to support database-backed sessions, cache, queue setup, and MongoDB-aware user model behavior.
- Refined authentication and profile handling to align with the portal structure and active-user role permissions.

### Fixed

- Corrected the browser-session authentication flow and protected-route setup for password reset and authenticated profile actions.

## [Unreleased] - 2026-10-23

### Added

- Added web password reset pages and submission handlers, including reset email links, password updates from the profile, and a 10-minute reset-token lifetime.
- Added reactivation actions for users and departments, with audit entries for activation changes.
- Added encrypted demo archive documents to the database seeder.
- Added profile-photo upload and display support to the web profile and navigation.

### Changed

- Expanded resource management dialogs with confirmation flows, success notifications, and user or department reactivation controls.
- Added sortable audit-log columns and updated the Super Admin charts to show user growth and department compliance views.
- Updated archive and avatar uploads to validate file signatures and read or write files through the configured storage paths.
- Improved profile, reset-password, evidence-upload, and Super Admin layouts for clearer responsive presentation.

### Fixed

- Prevented deactivation or role demotion of Super Admin accounts, and ensured Super Admin accounts remain active.
- Deactivated active users assigned to a department when that department is deactivated; blocked user reactivation while an assigned department remains inactive.
- Corrected audit-log MongoDB identifier handling and normalized active-status values in user listings.
- Fixed stateful browser-session logout and inactive-account handling for Sanctum authentication.
- Corrected reset-token expiration handling and reset-email URL generation.

## [Unreleased] - 2026-10-22

### Added

- Added live System Health checks for the API, realtime service, database, and push configuration on the Super Admin dashboard.

### Changed

- Updated the Super Admin dashboard to show recent audit activity and a six-month cumulative user-growth trend from current data.
- Tightened the Users toolbar with a compact role filter and create-user action, and reduced the notification overlay close control size.

### Fixed

- Reverted the recent Super Admin create-user modal and keyboard-handling experiments, restoring the earlier role-filter dropdown presentation.
- Removed persistent chart tooltip overlays so department compliance bars display clearly in USTP gold; replaced the placeholder crest and malformed notification glyph with the USTP emblem and a rounded bell icon.



## [Unreleased] - 2026-10-20

### Added

- Added Laravel Blade pages and navigation for the Super Admin, Admin, Auditor, and Auditee portals, including role dashboards and their user, department, archive, compliance, notification, report, and settings screens.
- Added login, forgot-password, and profile views, plus web logout handling and stateful Sanctum authentication for browser sessions.
- Added authenticated profile-photo upload and retrieval. Accepted formats are JPG, PNG, and WebP, up to 2 MB.
- Added demo data seeding to the main database seeder.
- Added a shared resource page for searchable, paginated records and common user and department management actions.

### Changed

- Updated portal layouts and styling to improve responsive spacing, sidebar navigation, dashboard cards, forms, tables, dialogs, and button affordances.
- Improved the Super Admin Users and Departments dialogs with clear headers, vertically stacked fields, and distinct action footers.
- Standardized role badges across the Roles and Users pages.
- Added archive search by file name or code, and completed report metrics for total and compliant checks.
- Improved login handling with remember-me support and a five-attempt-per-minute throttle.

### Fixed

- Corrected search labels and icon spacing for Users, Archive Repository, and Audit Logs.
- Centered the Archives and Audit Logs empty states with consistent icon spacing and padding.
- Improved spacing and responsive layout on Roles and Settings pages.
- Refined sign-out button sizing and neutral colors.
- Updated sidebar and header profile images to use each signed-in user’s uploaded photo, with initials as the fallback.



## [Unreleased] - 2026-12-09

### Added

- Added a role-aware notification Action Center with All, Requires action, and Unread filters, true workflow-backed action counts, exact record navigation, legacy evidence-request deep-link support, and an unavailable-record state when access or the target no longer exists.
- Added Super Admin notifications when an audit plan is submitted for authorization, with deduplicated notices and a link to the submitted plan.

### Fixed

- Preserved tab-specific session routing when opening notifications and prevented repeated clicks from triggering duplicate navigation.
