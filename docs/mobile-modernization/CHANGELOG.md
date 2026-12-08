# CompliTrack Mobile Modernization — Changelog

All notable changes to the mobile modernization project are documented here.

## [Phase 1.7 - Stabilization & Stabilization Verification] - 2026-12-05

### Added
- **Explicit API Versioning**: Updated `AuthRepository` to explicitly use `/api/v2/auth/...` endpoints while unmigrated repositories correctly retain `/api/v1/...` without automatic write fallbacks.
- **Stabilization Verification**: Executed full Flutter test suite; all 39 mobile unit and widget tests passed successfully (`All tests passed!`).
- **Documentation & Rollback Alignment**: Updated all 13 modernization documents, mapping precise API v2 contracts, Figma node references (`188:11912`, `188:11930`, `188:11966`, `188:12051`, `188:12591`, `188:13300`, `188:13741`), and stabilization verification results.
