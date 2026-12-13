<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $db = DB::connection('mongodb')->getMongoDB();
        $db->selectCollection('audit_plan_authorization_evidence')->createIndex(['evidenceKey' => 1], [
            'name' => 'audit_plan_authorization_evidence_key', 'unique' => true,
            'partialFilterExpression' => ['evidenceKey' => ['$type' => 'string']],
        ]);
        $db->selectCollection('audit_plan_authorization_evidence')->createIndex(
            ['planRevisionId' => 1, 'planVersion' => 1, 'snapshotHash' => 1, 'verificationStatus' => 1],
            ['name' => 'audit_plan_authorization_exact_version']
        );
        $db->selectCollection('audits')->createIndex(['publicationAssignmentKey' => 1], [
            'name' => 'audit_plan_publication_assignment_key', 'unique' => true,
            'partialFilterExpression' => ['publicationAssignmentKey' => ['$type' => 'string']],
        ]);
        $db->selectCollection('audits')->createIndex(['publicationKey' => 1, 'auditorId' => 1], ['name' => 'audit_plan_publication_lookup']);
    }

    public function down(): void
    {
        $db = DB::connection('mongodb')->getMongoDB();
        $db->selectCollection('audit_plan_authorization_evidence')->dropIndex('audit_plan_authorization_evidence_key');
        $db->selectCollection('audit_plan_authorization_evidence')->dropIndex('audit_plan_authorization_exact_version');
        $db->selectCollection('audits')->dropIndex('audit_plan_publication_assignment_key');
        $db->selectCollection('audits')->dropIndex('audit_plan_publication_lookup');
    }
};
