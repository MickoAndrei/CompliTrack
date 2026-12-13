# CompliTrack Mobile — Revised Current System Audit

## 1. Executive Summary
Following a rigorous re-inspection of the CompliTrack development source code (`app/`, `routes/`, `database/`, `tests/`), this audit establishes the precise architectural boundaries between the Laravel backend and the Flutter mobile application (`mobile/`).

## 2. Backend Architecture Audit (`app/`)
- **Controllers (`app/Http/Controllers/Api/V1/`)**:
  - `AuthController`: Handles login, me, logout, password change, avatar upload.
  - `AuditPlanController`: Handles audit plan creation, attachments, preview, team options, assignments, export.
  - `ComplianceCheckController`: Manages assigned C/N/O compliance checks, status updates, and verification.
  - `QmsArchiveController` & `QmsFolderController`: QMS document management, folder tree, grants, and sharing.
  - `UserController`, `DepartmentController`, `OrganizationController`: Institutional structures, campus/college scopes.
  - `SuperAdminDashboardController`, `SettingsController`, `AuditLogController`: Administration and system health.
- **Middleware**: `auth:sanctum,api`, `EnsureUserIsActive`, `RoleMiddleware` (roles 0, 1, 2, 3), `SystemAccess`.
- **Database (`app/Models/`)**: MongoDB ODM models (`User`, `Department`, `AuditPlan`, `ComplianceCheck`, `ArchiveDocument`, `QmsFolder`, `Role`, `Campus`, `College`, `IqaCluster`).

## 3. Flutter Application Audit (`mobile/`)
- **Architecture**: Feature-based structure (`lib/core/`, `lib/data/`, `lib/presentation/`).
- **Dependencies**: `dio`, `go_router`, `provider`, `flutter_secure_storage`, `socket_io_client`, `fl_chart`, `file_picker`, `cunning_document_scanner`, `google_fonts`, `intl`.
- **Identified Gaps**: Mobile currently lacks API v2 explicit selection, institutional navigation drawer parity, granular CAR verification/closure flows, and full C/N/O checklist evaluation parity with web.
