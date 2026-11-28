// Select the intended application database in MongoDB Compass/mongosh first.
// Additive only: no record updates, deletes, seeding, or index drops.
// Safe to rerun. Drafts without an IQA number do not conflict with each other.

if (!db.getCollectionNames().includes('audit_plans')) {
  db.createCollection('audit_plans');
}

db.audit_plans.createIndex(
  { iqaNoNormalized: 1 },
  {
    unique: true,
    partialFilterExpression: { iqaNoNormalized: { $type: 'string', $gt: '' } },
    name: 'audit_plans_iqa_no_unique'
  }
);
db.audit_plans.createIndex({ status: 1, updatedAt: -1 }, { name: 'audit_plans_status_updated' });
db.audit_plans.createIndex({ createdBy: 1, createdAt: -1 }, { name: 'audit_plans_created_by' });
db.audit_plans.createIndex({ 'header.unitIds': 1 }, { name: 'audit_plans_unit_ids' });
db.audit_plans.createIndex({ legacyArchiveId: 1 }, { sparse: true, name: 'audit_plans_legacy_archive' });
db.audit_plans.createIndex({ finalizedArchiveId: 1 }, { sparse: true, name: 'audit_plans_finalized_archive' });

print('Initialized audit_plans collection indexes.');
