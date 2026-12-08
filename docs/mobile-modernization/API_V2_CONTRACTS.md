# CompliTrack Mobile — API v2 Contracts & Version Mapping

## 1. Architectural Principles & Versioning
- **Explicit Version Selection**: Mobile client utilizes explicit versioned paths (`/api/v2/...` for authentication, Super Admin dashboard, and user directory; `/api/v1/...` for unmigrated backend domains). No automatic write fallback between versions is permitted.
- **Authentication**: Bearer token via Laravel Sanctum / JWT (`Authorization: Bearer <token>`).
- **Headers**: `Content-Type: application/json`, `Accept: application/json`.
- **Middleware**: `auth:sanctum,api`, `EnsureUserIsActive`, `RoleMiddleware`, `SystemAccess`.

## 2. Implemented API v2 Contracts

### Authentication (`/api/v2/auth/...`)
- Login (`POST`), Me (`GET`), Logout (`POST`), Avatar (`GET/POST`), Password Reset/Change.

### Super Admin Dashboard & Health (`/api/v2/system/dashboard`, `/health`)
- `role:0` middleware enforced. Returns operational stats, growth, technical activity, and 6-component health telemetry.

### User Directory (`GET /api/v2/users`, `GET /api/v2/users/{id}`, `GET /api/v2/users/options`)
- *Endpoints*:
  - `GET /api/v2/users` (Middleware: `role:0,1` — Super Admin & ATL scoped directory listing with pagination and filters).
  - `GET /api/v2/users/{id}` (Middleware: `role:0,1` — User detail inspection).
  - `GET /api/v2/users/options` (Middleware: `role:0` — Super Admin only administrative reference options).
- *Parameters for list*: `roleId`, `departmentId`, `responsibility`, `status`, `search`, `page`, `perPage`, `management`, `includeSummary`, `includeOptions`.
- *Response Schema (200 OK)*:
  ```json
  {
    "data": [
      {
        "id": "string",
        "userCode": "string",
        "fullName": "string",
        "email": "string",
        "roleId": "integer",
        "roleSlug": "string",
        "isActive": "boolean"
      }
    ],
    "meta": {
      "currentPage": 1,
      "perPage": 20,
      "total": 1,
      "lastPage": 1
    }
  }
  ```
