# CompliTrack Mobile — Revised Phased Implementation Plan

## Overview
This implementation plan outlines the systematic, incremental modernization of the CompliTrack Flutter mobile application based on the verified **`Development` branch** and integrated with the **CompliTrack UI/UX Engineering Skill (`skills/complitrack-ui/SKILL.md`)** and its progressive reference documents.

## Architectural & Design Strategy
- **Base Reference Branch**: `Development` (authoritative for current backend and web workflows).
- **UI Design System**: CompliTrack UI Skill (`skills/complitrack-ui/SKILL.md`), incorporating institutional branding (USTP Navy `#00205B`, USTP Gold `#FFC72C`, Background `#F5F7FA`, Primary Text `#0F172A`, Poppins headings, Instrument Sans body typography, and institutional navigation drawer).
- **Architecture**: Feature-based Clean Architecture (Presentation, Business Logic / Providers, Data Repositories, Network Services).
- **API Versioning**: Explicit API v2 selection with verified compatibility handling (no automatic v1 fallback for write operations).

## Phased Implementation Sequence (Vertical Slices)

### Phase 0: System Assessment, Baseline Verification & UI Skill Integration (Completed)
- Exhaustive code audit on `Development` branch, baseline verification (`php artisan test` & `flutter test`), UI skill reconciliation (`SKILL_RECONCILIATION.md`), requirements traceability, and architecture decisions.

### Phase 1: Core Infrastructure, Authentication & Navigation Drawer
- Secure token storage, Dio API v2 client with explicit version selection, AuthProvider, Login/Auth screens, and the institutional navigation drawer shell replacing outdated bottom navigation.

### Phase 2: Super Admin Administration & System Dashboards
- Super Admin dashboard, system health monitors, user management CRUD, role and permission configuration, audit logs, and database status inspection.

### Phase 3: Audit Planning & Multi-Campus Scheduling
- Audit plan creation, multi-campus scheduling, audit team assignment, secretary assignment, daily schedules (sessions/meetings/lunch), and plan export/print views.

### Phase 4: Audit Assignments & Authorization
- Audit assignment management, independence validation, authorized preview evidence attachments, and unassigned access controls.

### Phase 5: Auditor Workspace & C/N/O Checklist Evaluation
- Auditor dashboard, compliance checks listing, C/N/O checklist evaluation form (strictly separate from legacy compliance checks), evidence review, and finding submission.

### Phase 6: Auditee Workspace & Document Scanning Evidence
- Auditee dashboard, assigned findings view, document scanning (`cunning_document_scanner`), file picker uploads, response submission, and activity history.

### Phase 7: ATL Reviews & Revision Workflows
- Audit review queue, submission validation, revision feedback, return-for-revision, and acceptance workflows.

### Phase 8: Corrective Action Monitoring (CAR) & Verification
- CAR register, authorized verification (`cars.verify`), formal closure (`cars.close`), and status timeline tracking.

### Phase 9: QMS Document Management & Versioning
- Folder tree navigation, star/bookmarking, document versioning, secure viewer/editor integration, and access permission management.

### Phase 10: Annual Reports, Analytics & Final Verification
- Annual IQA reports (year/plan filters, CSV export, printable layout), end-to-end integration testing, accessibility audit, and production rollout.
