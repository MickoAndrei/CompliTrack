# CompliTrack Mobile — API v2 Contracts & Version Mapping

## 1. Architectural Principles & Versioning
- **Explicit Version Selection**: Mobile client utilizes explicit versioned paths (`/api/v2/...` for authentication and Super Admin dashboard; `/api/v1/...` for unmigrated backend domains). No automatic write fallback between versions is permitted.
- **Authentication**: Bearer token via Laravel Sanctum / JWT (`Authorization: Bearer <token>`).
- **Headers**: `Content-Type: application/json`, `Accept: application/json`.
- **Middleware**: `auth:sanctum,api`, `EnsureUserIsActive`, `RoleMiddleware` (`role:0` for Super Admin endpoints), `SystemAccess`.

## 2. Implemented API v2 Contracts

### Authentication (`/api/v2/auth/...`)
- Login (`POST`), Me (`GET`), Logout (`POST`), Avatar (`GET/POST`), Password Reset/Change.

### Super Admin Dashboard (`GET /api/v2/system/dashboard`)
- *Middleware*: `auth:sanctum,api`, `EnsureUserIsActive`, `SystemAccess`, `role:0` (Super Admin only).
- *Response Schema (200 OK)*:
  ```json
  {
    "data": {
      "stats": {
        "totalUsers": 12,
        "activeUsers": 11,
        "pendingActivation": null
      },
      "userGrowth": [
        { "month": "Jun 2026", "count": 2 }
      ],
      "growthUnavailable": null,
      "recentTechnicalActivity": [
        { "label": "Signed in", "at": "2026-12-05T08:00:00Z" }
      ],
      "generatedAt": "2026-12-05T08:00:00Z"
    }
  }
  ```

### Super Admin Health (`GET /api/v2/system/dashboard/health`)
- *Middleware*: `auth:sanctum,api`, `EnsureUserIsActive`, `SystemAccess`, `role:0` (Super Admin only).
- *Response Schema (200 OK)*:
  ```json
  {
    "data": {
      "overall": "Operational",
      "components": [
        { "name": "Laravel web application", "status": "Operational", "detail": "..." }
      ],
      "database": { "allocatedBytes": 1048576, "capacityBytes": null, "availableBytes": null },
      "attention": [],
      "checkedAt": "2026-12-05T08:00:00Z",
      "validForSeconds": 120
    }
  }
  ```
