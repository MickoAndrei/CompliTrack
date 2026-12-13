# CompliTrack Mobile Modernization — Requirements Traceability Matrix

## 1. Traceability Overview
This matrix maps verified institutional requirements (`NAV-01`–`33`, `SA-*`, `ATL-*`, `AU-*`, `AE-*`, `CAR-*`, `QMS-*`) and UI skill standards to the mobile modernization implementation vertical slices on the `Development` branch.

## 2. Requirement Mapping Table

| Requirement ID / Scope | Description | Institutional Authority / Source | Target Mobile Vertical Slice | Verification Method |
| :--- | :--- | :--- | :--- | :--- |
| **`SA-01`–`04`** | Super Admin ICT administration, health monitors, user management | `SuperAdminDashboardController.php`, `users` routes | Phase 2: Super Admin Administration | PHPUnit & Widget Tests |
| **`ATL-01`–`06`** | Audit plan preparation, scheduling, team assignment, review queue | `AuditPlanController.php`, `AtlWorkspaceController.php` | Phase 3 & Phase 7: Audit Planning & ATL Reviews | Feature & API Tests |
| **`AU-01`–`06`** | Auditor checklist execution, C/N/O evaluation, evidence review | `ComplianceCheckController.php` | Phase 5: Auditor Workspace & Checklist | PHPUnit & Integration Tests |
| **`AE-01`–`04`** | Auditee evidence upload, document scanning, response tracking | `ArchiveController.php` | Phase 6: Auditee Workspace & Evidence | Widget & File Validator Tests |
| **`CAR-01`–`15`** | Corrective action monitoring, verification (`cars.verify`), closure (`cars.close`) | `ComplianceCheckController.php`, CAR register | Phase 8: CAR Monitoring & Verification | Authorization & Feature Tests |
| **`QMS-01`–`20`** | QMS document management, folder tree, versioning, permissions | `QmsArchiveController.php`, `QmsFolderController.php` | Phase 9: QMS Document Management | Repository & Tree Tests |
| **`NAV-01`–`33`** | Institutional navigation and workspace routing | Web layout, navigation drawer specs | Phase 1 & Throughout: Navigation Drawer | Navigation & Shell Tests |
| **`WCAG 2.2 AA`** | Contrast (`>=4.5:1`), touch targets (`>=48dp`), focus accessibility | `accessibility.md`, UI skill | All Phases | Automated accessibility checks & UI review |
