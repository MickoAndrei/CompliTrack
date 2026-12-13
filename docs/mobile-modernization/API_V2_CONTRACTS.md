# CompliTrack Mobile — API v2 Contracts & Version Mapping

## 1. Architectural Principles & Versioning
- **Explicit Version Selection**: Mobile client utilizes explicit versioned paths (`/api/v2/...` for authentication, Super Admin dashboard, user directory, and organization registry; `/api/v1/...` for unmigrated backend domains). No automatic write fallback between versions is permitted.
- **Authentication**: Bearer token via Laravel Sanctum / JWT (`Authorization: Bearer <token>`).
- **Headers**: `Content-Type: application/json`, `Accept: application/json`.
- **Middleware**: `auth:sanctum,api`, `EnsureUserIsActive`, `RoleMiddleware`, `SystemAccess`.

## 2. Implemented API v2 Contracts

### Authentication (`/api/v2/auth/...`)
- Login (`POST`), Me (`GET`), Logout (`POST`), Avatar (`GET/POST`), Password Reset/Change.

### Super Admin Dashboard & Health (`/api/v2/system/dashboard`, `/health`)
- `role:0` middleware enforced. Returns operational stats, growth, technical activity, and 6-component health telemetry.

### User Directory (`GET /api/v2/users`, `GET /api/v2/users/{id}`, `GET /api/v2/users/options`)
- `role:0,1` for directory listing/show; `role:0` for administrative options.

### Organization Registry (`GET /api/v2/organizations`, `GET /api/v2/organizations/search`)
- *Middleware*: `auth:sanctum,api`, `EnsureUserIsActive`, `SystemAccess`, `role:0,1` (Super Admin & ATL).
- *Endpoints*:
  - `GET /api/v2/organizations`: Returns university metadata, campuses, colleges, units, clusters, management flag, and institutional notice.
  - `GET /api/v2/organizations/search`: Super Admin search endpoint supporting `level` (`cluster`, `campus`, `college`, `unit`), `search`, `parentId`, `parentLevel`, and `campusMode`.
