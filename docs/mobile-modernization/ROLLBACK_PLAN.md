# CompliTrack Mobile — Rollback & Recovery Plan

## 1. Feature Branch Safety (`feature/mobile-modernization-phase1`)
- All Phase 1 changes are isolated on `feature/mobile-modernization-phase1`.
- In the event of a critical issue during stabilization, revert specific commits or reset to the base commit (`487e0a0c55712960b520449945b236d9507a200d`) without force-deleting the branch.

## 2. API Version Separation
- API v2 and v1 endpoints operate independently in the Laravel backend. Reverting mobile auth endpoints to v1 is supported by maintaining v1 route compatibility in `routes/api.php`.

## 3. Database Migration Safety
- All schema operations are strictly additive. No destructive database migrations or wipes are permitted.
