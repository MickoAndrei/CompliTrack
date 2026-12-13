<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->setRetention(86400);
    }

    public function down(): void
    {
        $this->setRetention(600);
    }

    private function setRetention(int $seconds): void
    {
        $db = DB::connection('mongodb')->getMongoDB();
        $collection = $db->selectCollection('password_reset_tokens');
        $exists = iterator_count($db->listCollections(['filter' => ['name' => 'password_reset_tokens']])) > 0;
        if ($exists) {
            foreach ($collection->listIndexes() as $index) {
                if ($index->getName() === 'password_reset_tokens_created_ttl') {
                    $db->command(['collMod' => 'password_reset_tokens', 'index' => [
                        'name' => $index->getName(), 'expireAfterSeconds' => $seconds,
                    ]]);
                    return;
                }
            }
        }
        $collection->createIndex(['createdAt' => 1], ['name' => 'password_reset_tokens_created_ttl', 'expireAfterSeconds' => $seconds]);
    }
};
