<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use MongoDB\BSON\UTCDateTime;
use MongoDB\Collection;

class PushInstallations
{
    public static function collection(): Collection
    {
        return DB::connection('mongodb')->getCollection('push_installations');
    }

    public function register(string $fid, string $userId, string $token): void
    {
        self::collection()->updateOne(
            ['_id' => $fid],
            ['$set' => [
                'userId' => $userId,
                'sessionHash' => hash('sha256', $token),
                'expiresAt' => new UTCDateTime(now()->addDays(30)),
            ]],
            ['upsert' => true],
        );
    }

    public function forgetSession(string $userId, string $token): void
    {
        self::collection()->deleteMany([
            'userId' => $userId,
            'sessionHash' => hash('sha256', $token),
        ]);
    }
}
