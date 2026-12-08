# CompliTrack Mobile Modernization — Changelog

All notable changes to the mobile modernization project are documented here.

## [Phase 2.4 - Organization Registry] - 2026-12-05

### Added
- **API v2 Organization Registry Endpoints**: Implemented versioned API v2 organization endpoints (`GET /api/v2/organizations`, `GET /api/v2/organizations/search`) mapped to `OrganizationController` under `role:0,1` and `role:0` middleware.
- **Flutter OrganizationRepository & Model**: Created `OrganizationRepository` and `OrganizationRegistryModel` to consume hierarchical university structure (campuses, colleges, units, and IQA clusters).
- **Organization Registry Screen**: Implemented production `OrganizationRegistryScreen` adapting Figma node `188:12239` to authoritative Development branch organizational hierarchy with campus filtering, search, collapsible college/unit groups, and satellite campus direct unit support.
- **Verification**: Executed Flutter test suite (39/39 passed) and static analysis (`flutter analyze` reported zero issues). Logged Figma node `188:12239`.
