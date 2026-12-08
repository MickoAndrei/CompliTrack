# CompliTrack Mobile — API v2 Contracts & Version Mapping

## 1. Architectural Principles & Versioning
- **Explicit Version Selection**: Mobile client utilizes explicit versioned paths (`/api/v2/...` for authentication and core services; `/api/v1/...` for unmigrated backend domains). No automatic write fallback between versions is permitted.
- **Authentication**: Bearer token via Laravel Sanctum / JWT (`Authorization: Bearer <token>`).
- **Headers**: `Content-Type: application/json`, `Accept: application/json`.
- **Error Handling**: Standardized JSON error response format (`{ "message": "...", "errors": { ... } }`).
- **Middleware**: `auth:sanctum,api`, `EnsureUserIsActive`, `RoleMiddleware`, `SystemAccess`.

## 2. Implemented API v2 Authentication Contracts

### Login (`POST /api/v2/auth/login`)
- *Middleware*: `throttle:5,1`, `SystemAccess`, active account validation (`EnsureUserIsActive`).
- *Request Schema*: `{ "email": "string (email)", "password": "string", "remember": "boolean (optional)" }`
- *Response Schema (200 OK)*: `{ "token": "string", "tokenType": "bearer", "expiresIn": "integer", "user": { ... } }`
- *Error Responses*: `401 Unauthorized` (Invalid email/password), `403 Forbidden` (Inactive account), `503 Service Unavailable` (Maintenance mode).

### Current User (`GET /api/v2/auth/me`)
- *Middleware*: `auth:sanctum,api`, `EnsureUserIsActive`, `SystemAccess`.
- *Response Schema (200 OK)*: `{ "user": { "id": "string", "fullName": "string", "email": "string", "roleId": "integer", ... } }`

### Logout (`POST /api/v2/auth/logout`)
- *Middleware*: `auth:sanctum,api`, `EnsureUserIsActive`, `SystemAccess`.
- *Response Schema (200 OK)*: `{ "message": "Logged out." }`

### Avatar Management (`GET/POST /api/v2/auth/avatar`)
- *Middleware*: `auth:sanctum,api`, `EnsureUserIsActive`.
- *Get*: Binary image response (`ResponseType.bytes`).
- *Post*: Multipart form-data (`avatar` file, max 2048KB).

### Password Recovery & Change (`POST /api/v2/auth/forgot-password`, `POST /api/v2/auth/reset-password`, `PATCH /api/v2/auth/password`)
- *Forgot Password*: Validates email, sends reset token.
- *Reset Password*: Validates email, token, new password, and confirmation.
- *Change Password*: Validates current password, new password (min 12 chars, different, confirmed).
