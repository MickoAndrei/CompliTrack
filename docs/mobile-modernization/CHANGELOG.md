# CompliTrack Mobile Modernization — Changelog

All notable changes to the mobile modernization project are documented here.

## [Phase 2.3 - User Management] - 2026-12-05

### Added
- **API v2 User Directory Endpoints**: Implemented versioned API v2 user listing, show, and options endpoints (`GET /api/v2/users`, `GET /api/v2/users/{id}`, `GET /api/v2/users/options`) protected by `role:0,1` middleware.
- **Flutter UserRepository Migration**: Migrated `UserRepository` read operations (`getUsers`, `getOptions`) to consume API v2 endpoints explicitly while preserving v1 write operations.
- **Verification**: Executed Flutter test suite (37/37 passed) and static analysis (`flutter analyze` reported zero issues).
