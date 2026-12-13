# CompliTrack Mobile — Database Structure & Impact Assessment

## 1. Safety & Production Integrity
- **Strict Prohibition**: Never wipe, reset, reseed, or modify production database records.
- **Additive Migrations**: All schema updates must be strictly additive and accompanied by Laravel migration files and MongoDB ODM indices.
- **Test Isolation**: All mobile testing must use isolated test databases and authorized development fixtures.

## 2. Verified MongoDB Collections & Schemas
- **`users`**: Stores user credentials, email, active status, organizational affiliation (`campus_id`, `college_id`), roles, and granular permissions (`cars.verify`, `cars.close`).
- **`departments` & `organizations`**: Institutional hierarchy (`Campuses`, `Colleges`, `Departments`, `Offices`, `IqaClusters`).
- **`audit_plans`**: Multi-campus audit plans, team mappings, secretary assignments, daily schedules (sessions, meetings, lunch), and attached evidence references.
- **`compliance_checks`**: Assigned findings, C/N/O results, auditor remarks, evidence review states, and corrective action references. Strictly separated from legacy compliance records.
- **`archive_documents` & `qms_folders`**: Hierarchical document management, version control, cryptographic checksum verification, and audit-specific sharing grants.
- **`notifications` & `audit_logs`**: Real-time event notifications and immutable system activity logs.
