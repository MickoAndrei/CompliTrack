<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/** Guard destructive test fixtures with server identity and database-prefix checks. */
trait UsesIsolatedMongo
{
    protected function connectToIsolatedMongo(string $databasePrefix): string
    {
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') {
            $this->markTestSkipped('Set RUN_MONGODB_AUDIT_TESTS=1 only for a verified isolated MongoDB server.');
        }

        $database = $databasePrefix.bin2hex(random_bytes(6));
        config(['database.connections.mongodb.database' => $database]);
        DB::purge('mongodb');
        $this->assertIsolatedMongoTarget($database, $databasePrefix);

        return $database;
    }

    protected function dropIsolatedMongo(string $database, string $databasePrefix): void
    {
        $this->assertIsolatedMongoTarget($database, $databasePrefix);
        DB::connection('mongodb')->getMongoClient()->dropDatabase($database);
        DB::purge('mongodb');
    }

    private function assertIsolatedMongoTarget(string $database, string $databasePrefix): void
    {
        $dsn = (string) config('database.connections.mongodb.dsn');
        $declaredIdentity = (string) getenv('MONGODB_TEST_SERVER_ID');
        if ($declaredIdentity !== 'ct-v61@127.0.0.1:27018'
            || !str_contains($dsn, '127.0.0.1:27018')
            || !str_contains($dsn, 'replicaSet=ct-v61')
            || !str_starts_with($database, $databasePrefix)
            || in_array($database, ['complitrack', 'complitrack_unit_test_boot', 'complitrack_audit_test_boot'], true)) {
            throw new \RuntimeException('MongoDB fixture target failed the explicit isolated server and database-name checks.');
        }

        $connection = DB::connection('mongodb');
        if ($connection->getMongoDB()->getDatabaseName() !== $database) {
            throw new \RuntimeException('Resolved MongoDB database differs from the isolated fixture database.');
        }
        $admin = $connection->getMongoClient()->selectDatabase('admin');
        $hello = $admin->command(['hello' => 1])->toArray()[0] ?? null;
        $status = $admin->command(['connectionStatus' => 1])->toArray()[0] ?? null;
        $authInfo = (array) ($status->authInfo ?? []);
        if (!$hello || ($hello->setName ?? null) !== 'ct-v61'
            || ($hello->me ?? null) !== '127.0.0.1:27018'
            || !($hello->isWritablePrimary ?? false)
            || count($authInfo['authenticatedUsers'] ?? []) !== 1) {
            throw new \RuntimeException('MongoDB fixture target is not the authenticated ct-v61 writable primary.');
        }
    }
}
