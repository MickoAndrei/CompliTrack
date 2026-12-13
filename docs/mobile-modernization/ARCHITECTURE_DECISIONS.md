# CompliTrack Mobile Modernization — Architecture Decisions

## 1. Architectural Decisions Record (ADR)

### ADR-01: Feature-Based Clean Architecture
- **Status**: Accepted
- **Context**: The existing mobile app structure (`mobile/lib/`) separates core, data, and presentation layers.
- **Decision**: Adopt a feature-based Clean Architecture separating presentation widgets/screens, business logic providers (`ChangeNotifier`), data repositories, and network services (`Dio` API client).
- **Consequences**: High maintainability, testability, and clear separation of concerns across modal workflows.

### ADR-02: Explicit API v2 Selection without Write Fallback
- **Status**: Accepted
- **Context**: Mobile integration requires robust contract stability.
- **Decision**: Introduce versioned `/api/v2` endpoints for modern mobile workflows with explicit version selection in the Dio client. No automatic write fallback to v1 is permitted to prevent silent contract failures.
- **Consequences**: Guarantees data integrity and transparent error handling.

### ADR-03: Institutional Navigation Drawer over 4-Tab Companion
- **Status**: Accepted
- **Context**: The legacy UI skill proposed a restricted 4-tab companion app, whereas the project objective requires full institutional feature parity with the web version.
- **Decision**: Replace the 4-tab bottom navigation with an institutional navigation drawer reflecting the web portal header and sidebar structure, providing full access to Super Admin, ATL, Auditor, and Auditee workspaces.
- **Consequences**: Complete web-mobile parity, consistent mental models for users across platforms.

### ADR-04: Centralized Design Tokens & Institutional Branding
- **Status**: Accepted
- **Context**: Visual consistency with USTP branding and Figma V2 designs.
- **Decision**: Implement centralized semantic tokens in Flutter (`CompliTrackTokens`) enforcing official USTP Navy (`#00205B`), USTP Gold (`#FFC72C`), Background (`#F5F7FA`), Primary Text (`#0F172A`), Poppins headings, and Instrument Sans body typography.
- **Consequences**: Unified visual identity across web and mobile.

### ADR-05: Encrypted Offline Storage & Reauthorization
- **Status**: Accepted
- **Context**: Fieldwork conditions require temporary offline drafts with strict institutional confidentiality.
- **Decision**: Restrict offline storage to encrypted app-private local storage (`flutter_secure_storage` / local secure database), with mandatory session reauthorization upon network reconnection and automatic data purging upon revocation.
- **Consequences**: Complies with institutional confidentiality rules (`institutional-boundaries.md`).
