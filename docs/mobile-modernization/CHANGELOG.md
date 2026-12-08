# CompliTrack Mobile Modernization — Changelog

All notable changes to the mobile modernization project are documented here.

## [Phase 2.3 Corrective - User Management] - 2026-12-05

### Added
- **Explicit Management Mode Selection**: Updated `UserRepository.getUsersPaged()` and `getUsers()` to accept an explicit `management` flag (Super Admin passes `management: true`, ATL and others pass `management: false`), resolving ATL directory regressions while respecting server-side authorization (`UserController.index()`).
- **User Detail Inspection**: Added `getUser(String id)` repository method and bottom sheet detail inspection modal in `UserManagementScreen`.
- **API v2 Options Endpoint Correction**: Corrected contract documentation for `GET /api/v2/users/options` as Super Admin only (`role:0`).
- **Verification**: Executed Flutter test suite (37/37 passed) and static analysis (`flutter analyze` reported zero issues).
