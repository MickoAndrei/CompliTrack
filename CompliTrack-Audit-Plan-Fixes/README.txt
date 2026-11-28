CompliTrack Audit Plan targeted fixes — based on synced November 25 source.

Back up or commit your local changes first. Extract into C:\dev\CompliTrack, preserving folders. If files changed since the reviewed versions, merge rather than overwrite.
Run php artisan view:clear, php artisan view:cache, npm run build, and reload.
Run the existing isolated MongoDB audit tests (RUN_MONGODB_AUDIT_TESTS=1 with your test environment), including AuditPlanApprovalMongoTest. Never use production DB.

Changes: DPM/SCP references; draft secretary optional; same-auditor and same-unit/same-reference overlap checks; clear non-session references; guard revisions once assignments exist; retry message on approval failure; duplicate JS methods removed; modal error visible; selected reference details in review; explicit all-to-all assignment behavior; hide unauthorized checklist creation; scoped CSS polish.

Limitations: no independent Laravel runtime/browser tests performed. The revision guard is intentionally conservative and does not implement a full amendment reconciliation workflow. Approval generation remains retry-based, not transactional. Explicit mapping uses separate schedule rows, not a new mapping data model. IQA concurrent uniqueness still needs database index design/migration. No files in Drive changed.
