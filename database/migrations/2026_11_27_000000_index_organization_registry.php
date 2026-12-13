<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        $db = DB::connection('mongodb')->getMongoDB();
        foreach (['campuses', 'colleges', 'departments'] as $name) {
            $db->selectCollection($name)->createIndex(['registryKey' => 1], ['name' => 'organization_registry_key', 'unique' => true,
                'partialFilterExpression' => ['registryKey' => ['$type' => 'string']]]);
        }
        $db->colleges->createIndex(['campusId' => 1, 'pilotEnabled' => 1], ['name' => 'organization_campus_scope']);
        $db->departments->createIndex(['collegeId' => 1, 'isActive' => 1], ['name' => 'organization_college_scope']);
    }

    public function down(): void
    {
        $db = DB::connection('mongodb')->getMongoDB();
        foreach (['campuses', 'colleges', 'departments'] as $name) { $db->selectCollection($name)->dropIndex('organization_registry_key'); }
        $db->colleges->dropIndex('organization_campus_scope');
        $db->departments->dropIndex('organization_college_scope');
        // Data recovery is explicit: organizations:backfill --rollback [--apply].
    }
};
