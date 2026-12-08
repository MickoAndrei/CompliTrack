# CompliTrack Mobile Modernization — Changelog

All notable changes to the mobile modernization project are documented here.

## [Phase 2.1 - Super Admin Dashboard] - 2026-12-05

### Added
- **API v2 Super Admin Dashboard**: Implemented versioned API v2 endpoints (`GET /api/v2/system/dashboard`, `GET /api/v2/system/dashboard/health`) mapped to authoritative Laravel services (`SuperAdminDashboard`, `SuperAdminDashboardHealth`) under `role:0` authorization.
- **Flutter Dashboard Repository Migration**: Migrated `SuperAdminRepository` and `SystemHealthRepository` to consume API v2 endpoints explicitly.
- **Physical Device & Test Verification**: Updated unit test suites for API v2 repository endpoints; all 39 mobile tests passed successfully (`All tests passed!`). Logged Figma MCP usage for Super Admin dashboard (`188:11997`).
