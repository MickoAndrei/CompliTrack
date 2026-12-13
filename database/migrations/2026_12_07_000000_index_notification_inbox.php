<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $notifications = DB::connection('mongodb')->getMongoDB()->selectCollection('notifications');
        $notifications->createIndex(['recipientUserId' => 1, 'isRead' => 1], ['name' => 'notification_recipient_read']);
    }

    public function down(): void
    {
        $notifications = DB::connection('mongodb')->getMongoDB()->selectCollection('notifications');
        $notifications->dropIndex('notification_recipient_read');
    }
};
