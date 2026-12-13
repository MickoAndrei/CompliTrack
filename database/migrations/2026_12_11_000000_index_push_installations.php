<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $installations = DB::connection('mongodb')->getCollection('push_installations');
        $installations->createIndex(['userId' => 1, 'sessionHash' => 1], ['name' => 'push_installation_session']);
        $installations->createIndex(['expiresAt' => 1], ['name' => 'push_installation_expiry', 'expireAfterSeconds' => 0]);
    }

    public function down(): void
    {
        $installations = DB::connection('mongodb')->getCollection('push_installations');
        $installations->dropIndex('push_installation_session');
        $installations->dropIndex('push_installation_expiry');
    }
};
