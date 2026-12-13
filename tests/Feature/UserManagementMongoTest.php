<?php

namespace Tests\Feature;

use App\Models\{Audit, College, Department, PasswordResetToken, User};
use App\Notifications\PasswordResetLink;
use Illuminate\Support\Facades\{DB, Hash, Notification};
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class UserManagementMongoTest extends TestCase
{
    private ?string $testDatabase = null;
    private User $super;
    private College $college;
    private $units;

    protected function setUp(): void
    {
        parent::setUp(); $this->withoutVite(); Notification::fake();
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') $this->markTestSkipped('Uses a randomly named isolated MongoDB database.');
        if (!str_contains((string) config('database.connections.mongodb.dsn'), '127.0.0.1:27018')) {
            throw new \RuntimeException('User tests require the isolated loopback MongoDB on port 27018.');
        }
        $this->testDatabase = 'complitrack_users_test_'.bin2hex(random_bytes(6));
        config(['database.connections.mongodb.database' => $this->testDatabase]); DB::purge('mongodb');
        $this->assertSame($this->testDatabase, DB::connection('mongodb')->getMongoDB()->getDatabaseName());
        DB::connection('mongodb')->getMongoDB()->users->createIndex(['email' => 1], ['unique' => true, 'name' => 'users_email_unique']);
        $this->super = $this->account(0);
        $this->college = College::create(['collegeName' => 'College of Engineering and Technology', 'collegeCode' => 'CET', 'campusName' => 'Claveria', 'isActive' => true, 'pilotEnabled' => true]);
        $this->units = collect(config('qms.departments'))->map(fn ($name, $code) => Department::create(['departmentName' => $name,
            'departmentCode' => $code, 'collegeName' => 'CET', 'collegeId' => $this->college->getKey(), 'unitType' => 'academic_department', 'ownershipVerified' => true, 'isActive' => true]))->values();
        $this->actingAs($this->super);
    }

    protected function tearDown(): void
    {
        if ($this->testDatabase) {
            $database = DB::connection('mongodb')->getMongoDB();
            if ($database->getDatabaseName() === $this->testDatabase && str_starts_with($this->testDatabase, 'complitrack_users_test_')) $database->drop();
            DB::purge('mongodb');
        }
        parent::tearDown();
    }

    private function account(int $role = 3, array $extra = []): User
    {
        return User::create($extra + ['fullName' => 'Test Account', 'email' => bin2hex(random_bytes(5)).'@example.test',
            'password' => Hash::make('Existing-test-password!'), 'roleId' => $role, 'isActive' => true]);
    }

    public function test_email_availability_does_not_claim_mailbox_verification(): void
    {
        $this->postJson('/api/v1/users/check-email', ['email' => ' Available@Example.test '])
            ->assertOk()->assertJsonPath('code', 'EMAIL_EXISTENCE_UNCONFIRMED')
            ->assertJsonPath('message', 'Email is available for registration.')
            ->assertJsonMissingPath('verificationMessage');
        $this->postJson('/api/v1/users/check-email', ['email' => 'invalid'])
            ->assertUnprocessable()->assertJsonPath('code', 'EMAIL_INVALID_FORMAT');
        $this->postJson('/api/v1/users/check-email', ['email' => strtoupper($this->super->email)])
            ->assertStatus(409)->assertJsonPath('code', 'EMAIL_ALREADY_REGISTERED');
    }

    public function test_setup_redemption_marks_email_verified(): void
    {
        $response = $this->postJson('/api/v1/users', $this->payload())->assertCreated();
        $user = User::find($response->json('data._id'));
        $this->assertNull($user->email_verified_at);
        $query = [];
        Notification::assertSentOnDemand(PasswordResetLink::class, function ($notification, $channels, $notifiable) use (&$query) {
            parse_str(parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_QUERY), $query);
            return true;
        });
        $this->postJson('/api/v1/auth/reset-password', $query + ['password' => 'Replacement-password!123', 'password_confirmation' => 'Replacement-password!123'])->assertOk();
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->patchJson('/api/v1/users/'.$user->getKey(), ['email' => 'changed@example.test'])->assertOk();
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_existing_email_returns_an_account_notification_without_creating_another_user(): void
    {
        $this->account(3, ['email' => 'Existing.Account@example.test']);
        $count = User::count();
        $this->postJson('/api/v1/users', $this->payload(['email' => 'existing.account@example.test']))
            ->assertStatus(409)->assertJsonPath('code', 'EMAIL_ALREADY_REGISTERED')->assertJsonValidationErrors('email');
        $this->assertSame($count, User::count());
        Notification::assertNothingSent();
    }

    public function test_setup_email_failure_rolls_back_the_user_token_log_and_counter_and_allows_retry(): void
    {
        $payload = $this->payload();
        $counter = DB::connection('mongodb')->getMongoDB()->selectCollection('counters');
        $counter->insertOne(['_id' => 'ATE', 'seq' => 7]);
        $existingToken = PasswordResetToken::create(['email' => $payload['email'], 'token' => 'previous-token', 'purpose' => 'password_reset']);
        $count = User::count();
        $logs = \App\Models\AuditLog::count();
        Notification::shouldReceive('send')->once()->andThrow(new \Symfony\Component\Mailer\Exception\TransportException('SMTP unavailable'));

        $this->postJson('/api/v1/users', $payload)->assertStatus(503)
            ->assertJsonPath('code', 'INVITATION_DELIVERY_FAILED')
            ->assertJsonPath('message', 'The setup email could not be sent. The account was not created. Please try again.')
            ->assertJsonMissingPath('data');
        $this->assertSame($count, User::count());
        $this->assertSame(0, User::where('email', $payload['email'])->count());
        $this->assertSame('previous-token', $existingToken->fresh()->token);
        $this->assertSame(1, PasswordResetToken::where('email', $payload['email'])->count());
        $this->assertSame($logs, \App\Models\AuditLog::count());
        $this->assertSame(7, $counter->findOne(['_id' => 'ATE'])->seq);

        Notification::fake();
        $this->postJson('/api/v1/users', $payload)->assertCreated()->assertJsonPath('setupEmailSent', true)
            ->assertJsonPath('data.userCode', 'ATE-0008');
        $this->assertSame(1, User::where('email', $payload['email'])->count());
        $this->assertSame(8, $counter->findOne(['_id' => 'ATE'])->seq);
        $this->assertSame($logs + 1, \App\Models\AuditLog::count());
        $this->assertNotSame('previous-token', $existingToken->fresh()->token);
        Notification::assertSentOnDemand(PasswordResetLink::class);
    }

    public function test_audit_failure_rolls_back_user_creation_before_sending_setup_email(): void
    {
        $count = User::count();
        $logs = \App\Models\AuditLog::count();
        $this->mock(\App\Services\AuditLogService::class, function ($mock) {
            $mock->shouldReceive('record')->once()->andReturnUsing(function (...$arguments) {
                (new \App\Services\AuditLogService())->record(...$arguments);
                throw new \RuntimeException('Synthetic logging failure after insertion');
            });
        });
        $this->postJson('/api/v1/users', $this->payload())->assertStatus(503)->assertJsonPath('code', 'USER_CREATION_FAILED');
        $this->assertSame($count, User::count());
        $this->assertSame($logs, \App\Models\AuditLog::count());
        $this->assertSame(0, PasswordResetToken::count());
        $this->assertSame(0, DB::connection('mongodb')->getMongoDB()->selectCollection('counters')->countDocuments());
        Notification::assertNothingSent();
    }

    public function test_creation_recovers_an_error_after_commit_and_replays_without_another_user_or_email(): void
    {
        $payload = $this->payload(); $key = (string) \Illuminate\Support\Str::uuid();
        DB::connection('mongodb')->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitted::class,
            function () { throw new \RuntimeException('Synthetic lost commit acknowledgement'); });
        $first = $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/users', $payload)->assertCreated();
        $id = $first->json('data._id');
        $this->postJson('/api/v1/users', $payload)->assertCreated()->assertJsonPath('data._id', $id)
            ->assertJsonPath('code', 'USER_CREATION_CONFIRMED')->assertJsonMissingPath('data.creationPayloadHash');
        $this->postJson('/api/v1/users', array_replace($payload, ['fullName' => 'Changed retry']))->assertStatus(409)
            ->assertJsonPath('code', 'CREATION_REQUEST_MISMATCH');
        $this->assertSame(1, User::where('email', $payload['email'])->count());
        $this->assertSame(1, PasswordResetToken::where('email', $payload['email'])->count());
        $this->assertSame(1, \App\Models\AuditLog::count());
        $this->assertSame(1, DB::connection('mongodb')->getMongoDB()->counters->findOne(['_id' => 'ATE'])->seq);
        Notification::assertSentOnDemandTimes(PasswordResetLink::class, 1);
        $this->actingAs($this->account(0))->postJson('/api/v1/users', $payload)->assertStatus(409)
            ->assertJsonPath('code', 'EMAIL_ALREADY_REGISTERED')->assertJsonMissingPath('data');
    }

    public function test_retry_while_the_original_transaction_is_pending_remains_unconfirmed_until_commit(): void
    {
        $payload = $this->payload(); $key = (string) \Illuminate\Support\Str::uuid();
        $request = \Illuminate\Http\Request::create('/api/v1/users', 'POST', $payload);
        $request->headers->set('Idempotency-Key', $key); $request->setUserResolver(fn () => $this->super);
        $attempt = new \App\Services\UserCreationAttempt($request);
        $connection = DB::connection('mongodb'); $database = $connection->getMongoDB();
        $database->counters->insertOne(['_id' => 'ATE', 'seq' => 0]);
        $original = $connection->getClient()->startSession(); $original->startTransaction();
        try {
            $database->counters->updateOne(['_id' => 'ATE'], ['$inc' => ['seq' => 1]], ['session' => $original]);
            $database->users->insertOne(array_merge($payload, $attempt->attributes(), [
                'userCode' => 'ATE-0001', 'password' => Hash::make('Synthetic-original-password!'), 'isActive' => true,
                'departmentId' => $this->units[0]->getKey(), 'archiveUnitIds' => [$this->units[0]->getKey()],
            ]), ['session' => $original]);
            $this->withHeader('Idempotency-Key', $key)->postJson('/api/v1/users', $payload)->assertStatus(503)
                ->assertJsonPath('code', 'CREATION_OUTCOME_UNKNOWN')->assertJsonMissingPath('data');
            $this->assertSame(0, User::where('email', $payload['email'])->count());
            $original->commitTransaction();
        } finally {
            if ($original->isInTransaction()) $original->abortTransaction();
            $original->endSession();
        }
        $this->postJson('/api/v1/users', $payload)->assertCreated()->assertJsonPath('data._id', (string) $attempt->id)
            ->assertJsonPath('code', 'USER_CREATION_CONFIRMED');
        $this->assertSame(1, User::where('email', $payload['email'])->count());
        $this->assertSame(1, $database->counters->findOne(['_id' => 'ATE'])->seq);
        $this->assertSame(0, \App\Models\AuditLog::count());
        Notification::assertNothingSent(); // The retry never submits another invitation.
    }

    public function test_commit_failure_aborts_creation_and_same_request_can_be_retried(): void
    {
        $payload = $this->payload(); $once = true;
        DB::connection('mongodb')->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitting::class,
            function () use (&$once) { if ($once) { $once = false; throw new \RuntimeException('Synthetic failure immediately before commit'); } });
        $this->withHeader('Idempotency-Key', (string) \Illuminate\Support\Str::uuid())->postJson('/api/v1/users', $payload)
            ->assertStatus(503)->assertJsonPath('code', 'CREATION_OUTCOME_UNKNOWN')->assertJsonMissingPath('data');
        $this->assertSame(0, User::where('email', $payload['email'])->count());
        $this->assertSame(0, PasswordResetToken::count());
        $this->assertSame(0, \App\Models\AuditLog::count());
        $this->assertSame(0, DB::connection('mongodb')->getMongoDB()->counters->countDocuments());
        $this->postJson('/api/v1/users', $payload)->assertCreated()->assertJsonPath('data.userCode', 'ATE-0001');
        $this->assertSame(1, User::where('email', $payload['email'])->count());
        // Mail is external: the first accepted message cannot be recalled when commit aborts.
        Notification::assertSentOnDemandTimes(PasswordResetLink::class, 2);
    }

    public function test_token_storage_failure_is_not_misreported_as_email_delivery_failure(): void
    {
        PasswordResetToken::saving(function () { throw new \RuntimeException('Synthetic token storage failure'); });
        $this->postJson('/api/v1/users', $this->payload())->assertStatus(503)->assertJsonPath('code', 'USER_CREATION_FAILED');
        $this->assertSame(0, User::where('email', $this->payload()['email'])->count());
        $this->assertSame(0, PasswordResetToken::count());
        $this->assertSame(0, \App\Models\AuditLog::count());
        $this->assertSame(0, DB::connection('mongodb')->getMongoDB()->counters->countDocuments());
        Notification::assertNothingSent();
    }

    public function test_duplicate_email_edit_race_returns_conflict_without_changing_the_account(): void
    {
        $target = $this->account(3); $before = $this->snapshot($target); $email = 'race-edit@example.test';
        User::updating(function ($user) use ($target, $email) {
            if ((string) $user->getKey() === (string) $target->getKey()) DB::connection('mongodb')->getMongoDB()->users->insertOne([
                'email' => $email, 'fullName' => 'Competing account', 'roleId' => 3, 'isActive' => true,
            ]);
        });
        $this->patchJson('/api/v1/users/'.$target->getKey(), ['email' => $email])->assertStatus(409)
            ->assertJsonPath('code', 'EMAIL_ALREADY_REGISTERED')->assertJsonValidationErrors('email');
        $this->assertSame($before, $this->snapshot($target->fresh()));
        $this->assertSame(0, \App\Models\AuditLog::count());
    }

    public function test_duplicate_email_responses_are_consistent_in_preflight_create_edit_and_index_race(): void
    {
        $email = 'existing@example.test'; $this->account(3, ['email' => $email]);
        $target = $this->account(3); $count = User::count();
        $expected = $this->postJson('/api/v1/users/check-email', ['email' => strtoupper($email)])->assertStatus(409)->json();
        $this->assertSame($expected, $this->postJson('/api/v1/users', $this->payload(['email' => $email]))->assertStatus(409)->json());
        $this->assertSame($expected, $this->patchJson('/api/v1/users/'.$target->getKey(), ['email' => $email])->assertStatus(409)->json());
        $this->assertSame($count, User::count());
        $payload = $this->payload();
        // Interleave a competing committed insert after the availability check, using the declared production unique index.
        User::creating(function ($user) use ($payload) {
            if ($user->email === $payload['email']) DB::connection('mongodb')->getMongoDB()->users->insertOne([
                'email' => $payload['email'], 'fullName' => 'Concurrent account', 'isActive' => true, 'roleId' => 3,
            ]);
        });
        $race = $this->postJson('/api/v1/users', $payload)->assertStatus(409)->assertJsonPath('code', 'EMAIL_ALREADY_REGISTERED')->json();
        $this->assertSame($expected, $race);
        $this->assertSame(1, User::where('email', $payload['email'])->count());
        $this->assertSame(0, PasswordResetToken::count());
        $this->assertSame(0, \App\Models\AuditLog::count());
        $this->assertSame(0, DB::connection('mongodb')->getMongoDB()->counters->countDocuments());
        Notification::assertNothingSent();
    }

    public function test_reset_is_atomic_and_web_and_api_share_hash_and_verification_policy(): void
    {
        $user = $this->account(); $original = $user->password; $token = str_repeat('a', 64);
        PasswordResetToken::create(['email' => $user->email, 'token' => hash('sha256', $token),
            'purpose' => 'account_setup', 'userId' => (string) $user->getKey(), 'createdAt' => now()->utc()]);
        $payload = ['email' => $user->email, 'token' => $token, 'password' => 'Replacement-password!123', 'password_confirmation' => 'Replacement-password!123'];
        $this->mock(\App\Services\AuditLogService::class, function ($mock) {
            $mock->shouldReceive('record')->once()->andReturnUsing(function (...$args) {
                (new \App\Services\AuditLogService())->record(...$args); throw new \RuntimeException('Synthetic reset audit failure');
            });
        });
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertStatus(500);
        $this->assertSame($original, $user->fresh()->password);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertSame(1, PasswordResetToken::count()); $this->assertSame(0, \App\Models\AuditLog::count());
        $this->app->instance(\App\Services\AuditLogService::class, new \App\Services\AuditLogService());
        $this->post('/reset-password', $payload)->assertRedirect('/login');
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->assertTrue(Hash::verifyConfiguration($user->fresh()->password));
        $this->assertNotNull($user->fresh()->email_verified_at);
        $this->assertSame(0, PasswordResetToken::count());
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable();
        PasswordResetToken::create(['email' => $user->email, 'token' => hash('sha256', $token),
            'purpose' => 'account_setup', 'userId' => (string) new ObjectId(), 'createdAt' => now()->utc()]);
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable();
    }

    public function test_position_indicator_uses_the_assigned_unit_or_college_instead_of_a_different_home_department(): void
    {
        $head = $this->account(3, ['departmentId' => $this->units[0]->getKey(),
            'archiveResponsibility' => 'department_head', 'archiveUnitIds' => [$this->units[1]->getKey()]]);
        $this->actingAs($head)->get('/auditee/profile')->assertOk()
            ->assertSee('Department Head &mdash; '.$this->units[1]->departmentName, false)
            ->assertDontSee('Department Head &mdash; '.$this->units[0]->departmentName, false);

        $dean = $this->account(3, ['departmentId' => $this->units[0]->getKey(),
            'archiveResponsibility' => 'college_dean', 'archiveCollegeIds' => [(string) $this->college->getKey()]]);
        $this->actingAs($dean)->get('/auditee/profile')->assertOk()
            ->assertSee('College Dean &mdash; '.$this->college->collegeName, false);

        $legacyHead = $this->account(3, ['departmentId' => (string) $this->units[0]->getKey(), 'archiveResponsibility' => 'department_head']);
        $this->assertSame($this->units[0]->departmentName, app(\App\Services\PositionScope::class)->label($legacyHead));
        $unassigned = $this->account(3, ['archiveResponsibility' => 'department_head']);
        $this->assertSame('Department / office not assigned', app(\App\Services\PositionScope::class)->label($unassigned));
    }

    public function test_new_atl_cluster_assignment_immediately_populates_audit_plan_coverage(): void
    {
        $cluster = \App\Models\IqaCluster::create(['code' => 'SYN-NEW-ATL', 'name' => 'Synthetic account cluster', 'isActive' => true]);
        $campus = \App\Models\Campus::create(['campusName' => 'Synthetic account campus', 'isActive' => true]);
        $this->college->update(['campusId' => $campus->getKey()]);
        \App\Models\IqaClusterMembership::create(['subjectLevel' => 'campus', 'subjectId' => (string) $campus->getKey(),
            'clusterId' => (string) $cluster->getKey(), 'clusterName' => $cluster->name,
            'effectiveDate' => now()->subDay()->toDateString(), 'verificationStatus' => 'unverified']);
        $id = $this->postJson('/api/v1/users', $this->payload(['roleId' => 1, 'departmentId' => null, 'officeName' => '',
            'archiveResponsibility' => 'cluster_administrator', 'archiveUnitIds' => [], 'archiveCollegeIds' => [],
            'archiveCluster' => (string) $cluster->getKey(), 'administrativeScopes' => []]))->assertCreated()->json('data._id');
        $this->actingAs(User::findOrFail($id))->getJson('/api/v1/audit-plans')->assertOk()
            ->assertJsonPath('canPrepare', true)->assertJsonCount(1, 'campuses')->assertJsonCount($this->units->count(), 'units');
        $this->assertSame(0, \App\Models\DesignationReference::count());
    }

    public function test_cluster_administrators_can_be_created_and_edited_with_cluster_choices(): void
    {
        $clusterA = (string) \App\Models\IqaCluster::create(['code'=>'SYN-A','name'=>'Synthetic Registered Alpha','isActive'=>true])->getKey();
        $clusterB = (string) \App\Models\IqaCluster::create(['code'=>'SYN-B','name'=>'Synthetic Registered Beta','isActive'=>true])->getKey();
        $this->getJson('/api/v1/users/options')->assertOk()
            ->assertJsonPath('options.clusters.0.name', 'Synthetic Registered Alpha')
            ->assertJsonPath('options.clusters.1.name', 'Synthetic Registered Beta');
        $payload = $this->payload(['departmentId' => null, 'officeName' => '',
            'archiveResponsibility' => 'cluster_administrator', 'archiveUnitIds' => [],
            'archiveCollegeIds' => [], 'archiveCluster' => $clusterA]);
        $id = $this->postJson('/api/v1/users', $payload)->assertCreated()
            ->assertJsonPath('data.archiveCluster', $clusterA)
            ->assertJsonPath('data.clusterName', 'Synthetic Registered Alpha')->json('data._id');
        $this->patchJson('/api/v1/users/'.$id, ['archiveCluster' => $clusterB])->assertOk()
            ->assertJsonPath('data.clusterName', 'Synthetic Registered Beta');
        $this->getJson('/api/v1/users/'.$id)->assertOk()->assertJsonPath('data.archiveCluster', $clusterB);
        $this->assertSame('Synthetic Registered Beta', app(\App\Services\PositionScope::class)->label(User::findOrFail($id)));
        $this->patchJson('/api/v1/users/'.$id, ['archiveCluster' => 'unknown'])->assertUnprocessable()->assertJsonValidationErrors('archiveCluster');
        $this->patchJson('/api/v1/users/'.$id, ['archiveCluster' => null])->assertUnprocessable()->assertJsonValidationErrors('archiveCluster');
        $this->patchJson('/api/v1/users/'.$id, ['archiveCollegeIds' => [(string) $this->college->getKey()]])->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$id, ['archiveResponsibility' => 'college_dean', 'archiveCluster' => null,
            'archiveCollegeIds' => [(string) $this->college->getKey()]])->assertOk()->assertJsonPath('data.archiveCluster', null);
        $this->patchJson('/api/v1/users/'.$id, ['archiveCluster' => $clusterA])->assertUnprocessable();
        $legacy = $this->account(3, ['archiveResponsibility' => 'cluster_administrator',
            'departmentId' => $this->units[0]->getKey(), 'archiveCollegeIds' => [$this->college->getKey()]]);
        $this->patchJson('/api/v1/users/'.$legacy->getKey(), ['archiveCluster' => $clusterA, 'archiveCollegeIds' => []])->assertOk()
            ->assertJsonPath('data.departmentId', (string) $this->units[0]->getKey())
            ->assertJsonPath('data.clusterName', 'Synthetic Registered Alpha');
        $this->actingAs($this->account(1))->patchJson('/api/v1/users/'.$id, ['archiveCluster' => $clusterA])->assertForbidden();
    }

    public function test_auditor_positions_can_be_created_and_changed_without_rewriting_audit_assignments(): void
    {
        $clusterB = (string) \App\Models\IqaCluster::create(['code'=>'SYN-B','name'=>'Synthetic Registered Beta','isActive'=>true])->getKey();
        $home = (string) $this->units[0]->getKey();
        $positionUnit = (string) $this->units[1]->getKey();
        $id = $this->postJson('/api/v1/users', $this->payload(['roleId' => 2,
            'departmentId' => $home, 'assignedDepartmentIds' => [$home],
            'archiveResponsibility' => 'department_head', 'archiveUnitIds' => [$positionUnit]]))
            ->assertCreated()->assertJsonPath('data.roleId', 2)
            ->assertJsonPath('data.archiveResponsibility', 'department_head')->json('data._id');
        foreach (config('qms.responsibilities') as $position) {
            $collegePosition = in_array($position, ['college_dean', 'college_secretary'], true);
            $cluster = $position === 'cluster_administrator';
            $payload = ['archiveResponsibility' => $position,
                'archiveUnitIds' => $collegePosition || $cluster ? [] : [$positionUnit],
                'archiveCollegeIds' => $collegePosition ? [(string) $this->college->getKey()] : [],
                'archiveCluster' => $cluster ? $clusterB : null];
            $this->patchJson('/api/v1/users/'.$id, $payload)->assertOk()
                ->assertJsonPath('data.roleId', 2)->assertJsonPath('data.archiveResponsibility', $position)
                ->assertJsonPath('data.departmentId', $home)->assertJsonPath('data.assignedDepartmentIds', [$home]);
            $actor = User::findOrFail($id);
            // The automatic-access redesign preserves Chair responsibility separately from audit assignments.
            // A recorded cluster alone grants no organizational or audit access.
            $expected = $position === 'department_head' ? [$home, $positionUnit] : ($cluster ? [] : [$home]);
            $this->assertEqualsCanonicalizing($expected, app(\App\Services\QmsArchiveAccess::class)->organizationalUnits($actor)->get()
                ->map(fn ($unit) => (string) $unit->getKey())->all());
        }
        $this->patchJson('/api/v1/users/'.$id, ['archiveResponsibility' => null, 'archiveUnitIds' => [],
            'archiveCollegeIds' => [], 'archiveCluster' => null])->assertOk()->assertJsonPath('data.archiveResponsibility', null);
        $this->actingAs(User::findOrFail($id))->patchJson('/api/v1/users/'.$id, ['archiveResponsibility' => 'faculty_staff'])->assertForbidden();
    }

    public function test_auditor_chair_scope_does_not_authorize_unassigned_audits_or_unshared_assignment_evidence(): void
    {
        [$home, $assigned, $chair, $unrelated] = $this->units->take(4)->all();
        $actor = $this->account(2, ['departmentId' => $home->getKey(), 'assignedDepartmentIds' => [$assigned->getKey()],
            'archiveResponsibility' => 'department_head', 'archiveUnitIds' => [$chair->getKey()]]);
        $assignment = Audit::create(['departmentId' => $assigned->getKey(), 'auditorId' => $actor->getKey(), 'status' => 'ready']);
        $notAssigned = Audit::create(['departmentId' => $chair->getKey(), 'auditorId' => $actor->getKey(), 'status' => 'ready']);
        $this->assertTrue(app(\App\Services\AuditAssignment::class)->eligible($actor, $assigned));
        $this->assertFalse(app(\App\Services\AuditAssignment::class)->eligible($actor, $chair));
        $this->assertSame([(string) $assignment->getKey()], app(\App\Services\AtlWorkspace::class)->audits($actor)->get()->map(fn ($a) => (string) $a->getKey())->all());
        $make = fn ($unit, $extra = []) => \App\Models\ArchiveDocument::create($extra + ['title' => 'Scope regression',
            'departmentId' => $unit->getKey(), 'collegeId' => $this->college->getKey(), 'ownershipVerified' => true,
            'visibility' => 'department', 'recordType' => 'file']);
        $chairFile = $make($chair);
        $unshared = $make($assigned);
        $foreign = $make($unrelated);
        $shared = $make($assigned, ['sharedAuditIds' => [$assignment->getKey()]]);
        $this->actingAs($actor);
        $visible = app(\App\Services\QmsArchiveAccess::class)->documents($actor)->get()->map(fn ($d) => (string) $d->getKey())->all();
        $this->assertContains((string) $chairFile->getKey(), $visible);
        $this->assertContains((string) $shared->getKey(), $visible);
        $this->assertNotContains((string) $unshared->getKey(), $visible);
        $this->assertNotContains((string) $foreign->getKey(), $visible);
        $this->get('/audits/'.$notAssigned->getKey())->assertNotFound();
    }

    public function test_auditee_creation_and_editing_do_not_require_an_office_position_name(): void
    {
        $payload = $this->payload(['archiveResponsibility' => null, 'archiveUnitIds' => []]);
        unset($payload['officeName']);
        $id = $this->postJson('/api/v1/users', $payload)->assertCreated()->assertJsonPath('data.officeName', null)->json('data._id');
        $this->patchJson('/api/v1/users/'.$id, ['fullName' => 'Updated account'])->assertOk()->assertJsonPath('data.fullName', 'Updated account');
    }

    public function test_an_additional_cet_department_can_be_created_and_used_for_positions_and_audit_eligibility(): void
    {
        $payload = ['departmentCode' => 'CET-NEW', 'departmentName' => 'Electrical Engineering', 'collegeName' => 'CET', 'campusName' => 'Claveria'];
        $id = $this->postJson('/api/v1/departments', $payload)->assertCreated()
            ->assertJsonPath('data.unitType', 'academic_department')->assertJsonPath('data.ownershipVerified', true)->json('data._id');
        $this->assertSame(6, Department::where('collegeName', 'CET')->count());
        $option = collect($this->getJson('/api/v1/users/options')->assertOk()->json('options.departments'))->firstWhere('_id', $id);
        $this->assertTrue($option['authorizedCet']);
        $this->assertTrue($option['auditEligible']);
        $head = $this->account(3, ['departmentId' => $this->units[0]->getKey()]);
        $this->patchJson('/api/v1/users/'.$head->getKey(), ['archiveResponsibility' => 'department_head', 'archiveUnitIds' => [$id]])->assertOk();
        $auditor = $this->account(2, ['departmentId' => $this->units[0]->getKey()]);
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [$id]])->assertOk();
        $this->assertTrue(app(\App\Services\AuditAssignment::class)->eligible($auditor->fresh(), Department::findOrFail($id)));
        $this->getJson('/api/v1/departments?includeSummary=1')->assertOk()->assertJsonCount(6, 'data')
            ->assertJsonPath('meta.total', 6)->assertJsonPath('summary.total', 6);
        $this->getJson('/api/v1/system/dashboard')->assertOk()->assertJsonMissingPath('data.stats.cetDepartments');
        $this->postJson('/api/v1/departments', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/departments', array_merge($payload, ['departmentCode' => 'CET-OTHER']))->assertUnprocessable();
        $this->postJson('/api/v1/organizations', ['level' => 'unit', 'parentId' => (string) $this->college->getKey(),
            'code' => 'DEAN', 'name' => 'Office of the Dean', 'kind' => 'college_office'])->assertCreated()->assertJsonPath('data.unitType', 'college_office');
    }

    private function payload(array $extra = []): array
    {
        return $extra + ['fullName' => 'New Department Head', 'email' => 'new@example.test', 'roleId' => 3,
            'departmentId' => (string) $this->units[0]->getKey(), 'officeName' => 'Department office',
            'archiveResponsibility' => 'department_head', 'archiveUnitIds' => [(string) $this->units[0]->getKey()], 'archiveCollegeIds' => []];
    }

    private function snapshot(User $user): string
    {
        $document = DB::connection('mongodb')->getMongoDB()->users->findOne(['_id' => new ObjectId((string) $user->getKey())]);
        return \MongoDB\BSON\Document::fromPHP($document)->toCanonicalExtendedJSON();
    }

    public function test_super_admin_can_assign_independent_auditors_to_registered_offices_without_changing_home_units(): void
    {
        $office = Department::create(['departmentName' => 'Office of the Dean', 'departmentCode' => 'CET-DEAN', 'collegeName' => 'CET',
            'collegeId' => $this->college->getKey(), 'unitType' => 'college_office', 'ownershipVerified' => true, 'isActive' => true]);
        $auditor = $this->account(2, ['departmentId' => $this->units[0]->getKey(), 'assignedDepartmentIds' => [$this->units[0]->getKey()]]);
        $options = $this->getJson('/api/v1/users/options')->assertOk()->json('options.departments');
        $option = collect($options)->firstWhere('_id', (string) $office->getKey());
        $this->assertTrue($option['auditEligible']);
        $this->assertFalse($option['authorizedCet'], 'An office must not become a sixth academic department.');
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [(string) $office->getKey()]])->assertOk()
            ->assertJsonPath('data.departmentId', (string) $this->units[0]->getKey());
        $this->assertTrue(app(\App\Services\AuditAssignment::class)->eligible($auditor->fresh(), $office));
        $this->assertInstanceOf(ObjectId::class, $auditor->fresh()->assignedDepartmentIds[0]);
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['departmentId' => (string) $office->getKey()])->assertUnprocessable();
        $outside = Department::create(['departmentName' => 'Outside Office', 'collegeName' => 'OTHER', 'unitType' => 'college_office', 'ownershipVerified' => true, 'isActive' => true]);
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [(string) $outside->getKey()]])->assertUnprocessable();
        $office->update(['ownershipVerified' => false]);
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [(string) $office->getKey(), (string) $this->units[1]->getKey()]])->assertOk();
        config(['organization.institutionalGovernanceEnabled' => true]);
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [(string) $office->getKey()]])->assertUnprocessable();
        $this->assertSame((string) $this->units[0]->getKey(), (string) $auditor->fresh()->departmentId);
        $atl = $this->account(1, ['departmentId' => $this->units[0]->getKey()]);
        $this->actingAs($atl)->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => []])->assertForbidden();
    }

    public function test_super_admin_can_correct_an_auditors_legacy_home_without_rewriting_historical_eligibility(): void
    {
        $legacy = Department::create(['departmentName' => '[DEMO] Engineering', 'unitType' => 'legacy_unclassified',
            'collegeName' => 'Collage of Engineering and Technology', 'isActive' => true, 'ownershipVerified' => false]);
        $auditor = $this->account(2, ['userCode' => 'AUD-LEGACY', 'departmentId' => (string) $legacy->getKey(),
            'assignedDepartmentIds' => [(string) $legacy->getKey()]]);
        $before = $auditor->getRawOriginal();
        // Merely granting eligibility cannot validate an unclassified home department.
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [(string) $this->units[1]->getKey()]])->assertUnprocessable();
        // The actual editor sends only the changed home field, retaining hidden legacy assignments.
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['departmentId' => (string) $this->units[0]->getKey()])->assertOk()
            ->assertJsonPath('data.departmentId', (string) $this->units[0]->getKey());
        foreach (['password', 'userCode', 'assignedDepartmentIds'] as $field) {
            $this->assertEquals($before[$field], $auditor->fresh()->getRawOriginal($field));
        }
        $this->assertInstanceOf(ObjectId::class, $auditor->fresh()->departmentId);
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [
            (string) $legacy->getKey(), (string) $this->units[0]->getKey(), (string) $this->units[1]->getKey(),
        ]])->assertOk();
        $eligibility = app(\App\Services\AuditAssignment::class);
        $this->assertTrue($eligibility->eligible($auditor->fresh(), $this->units[1]));
        $this->assertFalse($eligibility->eligible($auditor->fresh(), $this->units[0]));
        $this->assertFalse($eligibility->units()->contains(fn ($unit) => (string) $unit->getKey() === (string) $legacy->getKey()));
        $anotherLegacy = Department::create(['departmentName' => 'Other legacy', 'unitType' => 'legacy_unclassified', 'isActive' => true]);
        $snapshot = $this->snapshot($auditor->fresh());
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [
            (string) $legacy->getKey(), (string) $anotherLegacy->getKey(),
        ]])->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['departmentId' => (string) $legacy->getKey()])->assertUnprocessable();
        $this->assertSame($snapshot, $this->snapshot($auditor->fresh()));
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => []])->assertOk();
        $this->patchJson('/api/v1/users/'.$auditor->getKey(), ['assignedDepartmentIds' => [(string) $legacy->getKey()]])->assertUnprocessable();
    }

    public function test_creation_uses_existing_user_collection_and_password_setup_without_changing_existing_accounts(): void
    {
        $before = $this->snapshot($this->super);
        $response = $this->postJson('/api/v1/users', $this->payload())->assertCreated()->assertJsonPath('data.roleId', 3)
            ->assertJsonPath('data.archiveResponsibility', 'department_head')->assertJsonMissingPath('data.password');
        $created = User::find($response->json('data._id'));
        $this->assertStringStartsWith('ATE-', $created->userCode);
        $this->assertSame((string) $this->units[0]->getKey(), (string) $created->archiveUnitIds[0]);
        $this->assertNotEmpty($created->password); $this->assertNotEmpty(PasswordResetToken::where('email', $created->email)->first());
        Notification::assertSentOnDemand(PasswordResetLink::class);
        $this->assertSame($before, $this->snapshot($this->super));
        $this->postJson('/api/v1/users', $this->payload())->assertStatus(409)->assertJsonPath('code', 'EMAIL_ALREADY_REGISTERED');
    }

    public function test_college_responsibilities_are_college_scoped_and_reject_individual_departments(): void
    {
        foreach (['college_dean', 'college_secretary'] as $index => $responsibility) {
            $data = $this->payload(['email' => $responsibility.'@example.test', 'departmentId' => null,
                'archiveResponsibility' => $responsibility, 'archiveUnitIds' => [], 'archiveCollegeIds' => [(string) $this->college->getKey()]]);
            $this->postJson('/api/v1/users', $data)->assertCreated()->assertJsonPath('data.departmentId', null)->assertJsonPath('data.roleId', 3);
            $data['email'] = 'invalid-'.$index.'@example.test'; $data['departmentId'] = (string) $this->units[0]->getKey();
            $this->postJson('/api/v1/users', $data)->assertUnprocessable();
        }
    }

    public function test_invalid_organization_is_rejected_atomically_from_both_editors(): void
    {
        $person = $this->account(3, ['departmentId' => $this->units[0]->getKey()]); $before = $this->snapshot($person);
        $this->patchJson('/api/v1/users/'.$person->getKey(), ['fullName' => 'Must not save', 'archiveResponsibility' => 'department_head', 'archiveUnitIds' => [], 'archiveCollegeIds' => []])->assertUnprocessable();
        $this->assertSame($before, $this->snapshot($person));
        $legacy = Department::create(['departmentName' => 'Legacy', 'departmentCode' => 'OTHER', 'unitType' => 'academic_department', 'isActive' => true, 'ownershipVerified' => true]);
        foreach ([[], [(string) $legacy->getKey()], [(string) $this->units[0]->getKey(), (string) $this->units[1]->getKey()]] as $ids) {
            $this->patchJson('/api/v1/documents/organization/'.$person->getKey(), ['responsibility' => 'department_head', 'unitIds' => $ids, 'collegeIds' => []])->assertForbidden();
        }
        $this->patchJson('/api/v1/users/'.$person->getKey(), ['archiveResponsibility' => 'department_head', 'archiveUnitIds' => [(string) $this->units[1]->getKey()], 'archiveCollegeIds' => []])->assertOk();
        $this->assertSame(3, $person->fresh()->roleId);
    }

    public function test_removed_position_is_unavailable_and_rejected_without_changing_accounts(): void
    {
        $this->assertNotContains('department_secretary', config('qms.responsibilities'));
        $person = $this->account(3, ['departmentId' => $this->units[0]->getKey()]);
        $before = $this->snapshot($person);
        $this->postJson('/api/v1/users', $this->payload(['archiveResponsibility' => 'department_secretary']))->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$person->getKey(), [
            'archiveResponsibility' => 'department_secretary', 'archiveUnitIds' => [(string) $this->units[0]->getKey()],
        ])->assertUnprocessable();
        $this->assertSame($before, $this->snapshot($person));
        $this->get('/super-admin/departments')->assertRedirect('/super-admin/organizations');
        $this->get('/super-admin/organizations')->assertOk()->assertDontSee('Department Secretary');
    }

    public function test_removed_position_migration_preserves_identity_and_records_without_promoting_management_access(): void
    {
        $home = $this->units[0]; $other = $this->units[1];
        $person = $this->account(3, ['departmentId' => $home->getKey(), 'archiveResponsibility' => 'department_secretary',
            'archiveUnitIds' => [$other->getKey()], 'fullName' => '[MOCK] Department Secretary']);
        $person->forceFill(['mockSeedKey' => 'legacy-secretary'])->save();
        $personId = (string) $person->getKey();
        $before = $person->getRawOriginal();
        $dean = $this->account(3, ['archiveResponsibility' => 'college_secretary', 'archiveCollegeIds' => [$this->college->getKey()]]);
        $deanBefore = $this->snapshot($dean);
        $db = DB::connection('mongodb')->getMongoDB();
        $documentId = $db->archive_documents->insertOne(['uploadedByUserId' => $person->getKey(),
            'departmentId' => $home->getKey(), 'title' => '[MOCK] IT syllabus uploaded by Department Secretary',
            'mockSeedKey' => 'legacy-syllabus', 'encryptedPath' => 'preserve.enc'])->getInsertedId();
        $audit = Audit::create(['auditeeId' => $person->getKey(), 'departmentId' => $home->getKey(), 'status' => 'ready']);
        $auditBefore = $audit->fresh()->getRawOriginal();
        $migration = require database_path('migrations/2026_11_16_000000_remove_department_secretary_position.php');
        $migration->up(); $migration->up();
        $person->refresh();
        $this->assertSame($personId, (string) $person->getKey());
        foreach (['password', 'roleId', 'departmentId', 'email', 'isActive'] as $field) {
            $this->assertEquals($before[$field], $person->getRawOriginal($field));
        }
        $this->assertSame('faculty_staff', $person->archiveResponsibility);
        $this->assertSame([], $person->archiveUnitIds);
        $this->assertSame('[MOCK] Faculty Staff', $person->fullName);
        $this->assertSame($deanBefore, $this->snapshot($dean->fresh()));
        $this->assertEquals($auditBefore, $audit->fresh()->getRawOriginal());
        $document = $db->archive_documents->findOne(['_id' => $documentId]);
        $this->assertEquals($person->getKey(), $document['uploadedByUserId']);
        $this->assertSame('preserve.enc', $document['encryptedPath']);
        $this->assertSame('[MOCK] IT syllabus', $document['title']);
        $permissions = app(\App\Services\QmsFolderAccess::class)->permissions($person, $home);
        $this->assertTrue($permissions['view']);
        $this->assertFalse($permissions['upload']);
        $this->assertFalse($permissions['manage']);
        $this->assertFalse(app(\App\Services\QmsFolderAccess::class)->permissions($person, $other)['view']);
    }

    public function test_counts_filters_search_and_pagination_use_database_records_without_read_side_effects(): void
    {
        $inactiveUnit = Department::create(['departmentName' => 'Inactive', 'isActive' => false]);
        $active = $this->account(2, ['fullName' => 'Needle Person', 'userCode' => 'AUD-SEARCH', 'departmentId' => $inactiveUnit->getKey()]);
        $this->account(3, ['fullName' => 'Other', 'isActive' => false, 'departmentId' => $this->units[0]->getKey(), 'archiveResponsibility' => 'department_head']);
        $this->getJson('/api/v1/users?management=1&perPage=1')->assertOk()->assertJsonPath('summary.total', 3)
            ->assertJsonPath('summary.active', 2)->assertJsonPath('summary.auditors', 1)->assertJsonPath('summary.auditees', 1)
            ->assertJsonPath('meta.lastPage', 3)->assertJsonCount(1, 'data');
        foreach (['Needle', 'AUD-SEARCH', $active->email] as $search) $this->getJson('/api/v1/users?search='.urlencode($search))->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/users?roleId=0')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/users?status=inactive&responsibility=department_head&departmentId='.$this->units[0]->getKey())->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/users?roleId=2&status=inactive')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/users?roleId=99')->assertUnprocessable();
        $this->assertTrue($active->fresh()->isActive, 'Listing users must not deactivate them.');
    }

    public function test_related_query_count_stays_constant_and_mixed_bson_assignments_keep_their_meaning(): void
    {
        $people = collect();
        for ($index = 0; $index < 24; $index++) {
            $people->push($this->account($index < 2 ? 1 : 3, [
                'fullName' => sprintf('Person %02d', $index),
                'departmentId' => $index % 2 ? (string) $this->units[0]->getKey() : $this->units[0]->getKey(),
                'archiveUnitIds' => [$this->units[1]->getKey(), (string) $this->units[1]->getKey(), 'invalid-id'],
                'archiveCollegeIds' => [(string) $this->college->getKey()],
            ]));
        }
        foreach ([0, 1] as $index) {
            DB::connection('mongodb')->getMongoDB()->audits->insertOne([
                'reviewerId' => $index ? new ObjectId((string) $people[$index]->getKey()) : (string) $people[$index]->getKey(),
            ]);
        }
        $monitor = new \Tests\Support\MongoCommandCounter();
        \MongoDB\Driver\Monitoring\addSubscriber($monitor);
        try {
            $counts = [];
            foreach ([10, 20] as $size) {
                $monitor->counts = [];
                $response = $this->getJson('/api/v1/users?management=1&includeOptions=0&perPage='.$size)->assertOk()
                    ->assertJsonCount($size, 'data')->assertJsonPath('summary.total', 25)->assertJsonMissingPath('options')
                    ->assertJsonPath('data.0.isAuditTeamLeader', true)->assertJsonPath('data.0.canDeactivate', false)
                    ->assertJsonPath('data.1.isAuditTeamLeader', true)->assertJsonPath('data.2.canDeactivate', true)
                    ->assertJsonPath('data.0.departmentName', $this->units[0]->departmentName)
                    ->assertJsonPath('data.0.organizationalUnits', [$this->units[1]->departmentName])
                    ->assertJsonPath('data.0.organizationalColleges', [$this->college->collegeName]);
                $this->assertSame((string) $this->units[0]->getKey(), $response->json('data.0.departmentId'));
                $counts[] = $monitor->counts;
            }
            $this->assertSame($counts[0], $counts[1], 'Page size must not multiply database commands.');
            $this->assertSame(1, $counts[0]['find:departments'] ?? 0);
            $this->assertSame(1, $counts[0]['find:colleges'] ?? 0);
            $this->assertSame(1, $counts[0]['find:audits'] ?? 0);
            $this->assertSame(1, $counts[0]['aggregate:users'] ?? 0);
        } finally {
            \MongoDB\Driver\Monitoring\removeSubscriber($monitor);
        }
    }

    public function test_empty_relation_lists_do_not_query_related_collections(): void
    {
        $monitor = new \Tests\Support\MongoCommandCounter();
        \MongoDB\Driver\Monitoring\addSubscriber($monitor);
        try {
            $this->getJson('/api/v1/users?management=1&includeOptions=0')->assertOk()
                ->assertJsonPath('data.0.organizationalUnits', [])->assertJsonPath('data.0.organizationalColleges', [])
                ->assertJsonPath('data.0.canDeactivate', false);
            foreach (['departments', 'colleges', 'audits'] as $collection) {
                $this->assertSame(0, $monitor->counts['find:'.$collection] ?? 0);
            }
        } finally {
            \MongoDB\Driver\Monitoring\removeSubscriber($monitor);
        }
    }

    public function test_filter_options_can_be_omitted_and_are_fresh_and_authorized_when_requested(): void
    {
        $this->getJson('/api/v1/users?management=1')->assertOk()->assertJsonStructure(['options' => ['departments', 'colleges', 'responsibilities']]);
        $this->units[0]->update(['departmentName' => 'Updated department', 'isActive' => false]);
        $this->college->update(['isActive' => false]);
        $options = $this->getJson('/api/v1/users/options')->assertOk()->json('options');
        $changed = collect($options['departments'])->firstWhere('_id', (string) $this->units[0]->getKey());
        $this->assertSame('Updated department', $changed['name']);
        $this->assertFalse($changed['active']);
        $this->assertSame([], $options['colleges']);
        $this->getJson('/api/v1/users?management=1&includeOptions=0&page=2&perPage=1')->assertOk()->assertJsonMissingPath('options');
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->account($role))->getJson('/api/v1/users/options')->assertForbidden();
        }
    }

    public function test_edit_preserves_credentials_codes_and_legacy_relationships(): void
    {
        $legacy = Department::create(['departmentName' => 'Unclassified', 'unitType' => 'legacy_unclassified', 'isActive' => true]);
        $user = $this->account(3, ['userCode' => 'ATE-OLD', 'departmentId' => (string) $legacy->getKey(), 'archiveUnitIds' => [(string) $legacy->getKey()]]);
        $before = $user->getRawOriginal();
        $this->patchJson('/api/v1/users/'.$user->getKey(), ['fullName' => 'Updated Name', 'departmentId' => (string) $legacy->getKey(), 'archiveUnitIds' => [(string) $legacy->getKey()]])->assertOk();
        foreach (['password', 'userCode', 'departmentId', 'archiveUnitIds'] as $field) $this->assertEquals($before[$field], $user->fresh()->getRawOriginal($field));
    }

    public function test_self_super_admin_and_atl_protections_apply_to_all_write_paths(): void
    {
        $this->deleteJson('/api/v1/users/'.$this->super->getKey())->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$this->super->getKey(), ['isActive' => false])->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$this->super->getKey(), ['roleId' => 3])->assertUnprocessable();
        $other = $this->account(0); $this->deleteJson('/api/v1/users/'.$other->getKey())->assertUnprocessable();
        $atl = $this->account(1, ['departmentId' => $this->units[0]->getKey()]);
        Audit::create(['reviewerId' => $atl->getKey(), 'departmentId' => $this->units[0]->getKey(), 'status' => 'draft']);
        $this->deleteJson('/api/v1/users/'.$atl->getKey())->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$atl->getKey(), ['roleId' => 2])->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$atl->getKey(), ['departmentId' => (string) $this->units[1]->getKey()])->assertUnprocessable();
        $this->assertSame(1, $atl->fresh()->roleId);
        $this->actingAs($atl)->patchJson('/api/v1/users/'.$atl->getKey(), ['isActive' => false])->assertForbidden();
    }

    public function test_deactivation_reactivation_and_inactive_department_cannot_be_bypassed_by_edit(): void
    {
        $user = $this->account(3, ['departmentId' => $this->units[0]->getKey()]);
        $this->deleteJson('/api/v1/users/'.$user->getKey())->assertOk(); $this->assertFalse($user->fresh()->isActive);
        $this->postJson('/api/v1/users/'.$user->getKey().'/reactivate')->assertOk(); $this->assertTrue($user->fresh()->isActive);
        $this->units[0]->update(['isActive' => false]); $user->update(['isActive' => false]);
        $this->postJson('/api/v1/users/'.$user->getKey().'/reactivate')->assertUnprocessable();
        $this->patchJson('/api/v1/users/'.$user->getKey(), ['isActive' => true])->assertUnprocessable();
    }

    public function test_authorization_blocks_auditors_auditees_and_admin_scope_escalation(): void
    {
        $target = $this->account(3, ['departmentId' => $this->units[0]->getKey()]);
        foreach ([2, 3] as $role) {
            $this->actingAs($this->account($role))->getJson('/api/v1/users')->assertForbidden();
            $this->postJson('/api/v1/users', $this->payload())->assertForbidden();
            $this->patchJson('/api/v1/users/'.$target->getKey(), ['fullName' => 'Denied'])->assertForbidden();
            $this->postJson('/api/v1/users/'.$target->getKey().'/reset-password')->assertForbidden();
        }
        $this->actingAs($this->account(1))->getJson('/api/v1/users?management=1')->assertForbidden();
        $this->patchJson('/api/v1/users/'.$target->getKey(), ['roleId' => 0])->assertForbidden();
        $this->patchJson('/api/v1/users/'.$target->getKey(), ['archiveResponsibility' => 'college_dean', 'archiveCollegeIds' => [(string) $this->college->getKey()]])->assertForbidden();
    }

    public function test_detail_scope_and_audit_list_never_grant_unassigned_audits_by_department_membership(): void
    {
        $user = $this->account(2, ['departmentId' => $this->units[0]->getKey(), 'assignedDepartmentIds' => [$this->units[0]->getKey(), $this->units[1]->getKey()]]);
        $user->forceFill(['lastLoginAt' => now()->utc()])->save();
        Audit::create(['auditCode' => 'ASSIGNED-ONLY', 'auditorId' => $user->getKey(), 'departmentId' => $this->units[1]->getKey(), 'status' => 'draft']);
        Audit::create(['auditCode' => 'UNASSIGNED-SECRET', 'auditorId' => new ObjectId(), 'departmentId' => $this->units[1]->getKey(), 'status' => 'draft']);
        Audit::create(['auditCode' => 'HOME-CONFLICT', 'auditorId' => $user->getKey(), 'departmentId' => $this->units[0]->getKey(), 'status' => 'draft']);
        $response = $this->getJson('/api/v1/users/'.$user->getKey())->assertOk()->assertJsonMissingPath('data.scope.assignedAudits')
            ->assertDontSee('ASSIGNED-ONLY')->assertDontSee('UNASSIGNED-SECRET')->assertJsonMissingPath('data.password');
        $this->assertIsString($response->json('data.lastLoginAt'));
        $this->actingAs($user)->get('/audits')->assertOk()->assertSee('ASSIGNED-ONLY')->assertDontSee('UNASSIGNED-SECRET')->assertDontSee('HOME-CONFLICT');
        $this->actingAs($this->super)->patchJson('/api/v1/users/'.$user->getKey(), ['archiveResponsibility' => 'college_dean', 'archiveCollegeIds' => [(string) $this->college->getKey()]])->assertOk();
        $this->actingAs($user->fresh())->get('/audits')->assertOk()->assertSee('ASSIGNED-ONLY')->assertDontSee('UNASSIGNED-SECRET')->assertDontSee('HOME-CONFLICT');
    }

    public function test_reset_link_uses_existing_flow_and_does_not_change_password_until_used(): void
    {
        $user = $this->account(); $hash = $user->password;
        $this->postJson('/api/v1/users/'.$user->getKey().'/reset-password')->assertOk();
        $this->assertSame($hash, $user->fresh()->password); $this->assertNotNull(PasswordResetToken::where('email', $user->email)->first());
        Notification::assertSentOnDemand(PasswordResetLink::class);
        $this->getJson('/api/v1/users/'.$user->getKey())->assertOk()->assertJsonFragment(['action' => 'Sent password reset link']);
    }

    public function test_password_changes_do_not_create_return_or_log_reset_credentials(): void
    {
        \Illuminate\Support\Facades\Log::spy();
        $count = PasswordResetToken::count();
        $this->patchJson('/api/v1/auth/password', ['currentPassword' => 'Existing-test-password!',
            'password' => 'Replacement-password!123', 'password_confirmation' => 'Replacement-password!123'])
            ->assertOk()->assertJsonMissingPath('test_reset_link')->assertJsonMissingPath('stored_in');
        $this->assertSame($count, PasswordResetToken::count());
        $this->assertTrue(Hash::check('Replacement-password!123', $this->super->fresh()->password));
        \Illuminate\Support\Facades\Log::shouldNotHaveReceived('info');
    }

    public function test_reset_link_can_be_used_once_and_expired_links_cannot_change_credentials(): void
    {
        $user = $this->account(); $query = [];
        $this->postJson('/api/v1/users/'.$user->getKey().'/reset-password')->assertOk();
        Notification::assertSentOnDemand(PasswordResetLink::class, function ($notification, $channels, $notifiable) use (&$query) {
            parse_str(parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_QUERY), $query);
            return true;
        });
        $this->assertSame(hash('sha256', $query['token']), PasswordResetToken::where('email', $user->email)->first()->token);
        $payload = $query + ['password' => 'Replacement-password!123', 'password_confirmation' => 'Replacement-password!123'];
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertOk();
        $this->assertTrue(Hash::check($payload['password'], $user->fresh()->password));
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable();
        $hash = $user->fresh()->password;
        PasswordResetToken::create(['email' => $user->email, 'token' => hash('sha256', $query['token']), 'createdAt' => now()->subMinutes(11)]);
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable();
        $this->assertSame($hash, $user->fresh()->password);
    }

    public function test_ngrok_reset_link_and_original_device_completion_tracking(): void
    {
        config(['app.url' => 'https://undercook-ecosystem-detract.ngrok-free.dev']);
        $user = $this->account();
        $request = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $watch = $request->json('watch');
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $watch);
        $query = [];
        Notification::assertSentOnDemand(PasswordResetLink::class, function ($notification, $channels, $notifiable) use (&$query) {
            $url = $notification->toMail($notifiable)->actionUrl;
            $this->assertStringStartsWith('https://undercook-ecosystem-detract.ngrok-free.dev/reset-password?', $url);
            parse_str(parse_url($url, PHP_URL_QUERY), $query);
            return true;
        });
        $this->assertNotSame($watch, $query['token']);
        $this->postJson('/api/v1/auth/password-reset-status', ['watch' => $watch])->assertOk()->assertJson(['status' => 'pending'])->assertJsonMissingPath('token')->assertJsonMissingPath('email');
        Hash::driver('bcrypt')->setRounds(12);
        $this->postJson('/api/v1/auth/reset-password', $query + ['password' => 'Replacement-password!123', 'password_confirmation' => 'Replacement-password!123'])->assertOk();
        $this->postJson('/api/v1/auth/password-reset-status', ['watch' => $watch])->assertOk()->assertJson(['status' => 'completed']);
        $this->assertTrue(Hash::check('Replacement-password!123', $user->fresh()->password));
    }

    public function test_email_link_reset_on_another_device_completes_the_inbox_watch(): void
    {
        $user = $this->account();
        $watch = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->json('watch');
        $query = [];
        Notification::assertSentOnDemand(PasswordResetLink::class, function ($notification, $channels, $notifiable) use (&$query) {
            parse_str(parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_QUERY), $query);
            return true;
        });
        Hash::driver('bcrypt')->setRounds(12);
        $this->post('/reset-password', $query + ['password' => 'Replacement-password!123', 'password_confirmation' => 'Replacement-password!123'])->assertRedirect('/login');
        $this->postJson('/api/v1/auth/password-reset-status', ['watch' => $watch])->assertOk()->assertJsonPath('status', 'completed');
    }

    public function test_repeated_password_reset_requests_keep_the_original_link_and_track_both_devices(): void
    {
        $user = $this->account();
        $first = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $originalHash = PasswordResetToken::where('email', $user->email)->firstOrFail()->token;
        $second = $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect('/forgot-password');
        $this->assertSame($originalHash, PasswordResetToken::where('email', $user->email)->firstOrFail()->token);
        Notification::assertSentOnDemandTimes(PasswordResetLink::class, 1);
        $missing = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.test'])->assertOk();
        $this->assertSame($first->json('message'), $missing->json('message'));
        $this->assertSame($first->json('message'), $second->json('message'));

        $query = [];
        Notification::assertSentOnDemand(PasswordResetLink::class, function ($notification, $channels, $notifiable) use (&$query) {
            parse_str(parse_url($notification->toMail($notifiable)->actionUrl, PHP_URL_QUERY), $query);
            return true;
        });
        $this->postJson('/api/v1/auth/reset-password', $query + ['password' => 'Replacement-password!123', 'password_confirmation' => 'Replacement-password!123'])->assertOk();
        foreach ([$first->json('watch'), $second->json('watch')] as $watch) {
            $this->postJson('/api/v1/auth/password-reset-status', ['watch' => $watch])->assertOk()->assertJsonPath('status', 'completed');
        }
    }

    public function test_expired_password_reset_link_can_be_requested_again(): void
    {
        $user = $this->account();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $originalHash = PasswordResetToken::where('email', $user->email)->firstOrFail()->token;
        $this->travel(11)->minutes();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => $user->email])->assertOk();
        $this->assertNotSame($originalHash, PasswordResetToken::where('email', $user->email)->firstOrFail()->token);
        Notification::assertSentOnDemandTimes(PasswordResetLink::class, 2);
        $this->travelBack();
    }

    public function test_reset_watch_does_not_disclose_accounts_or_authorize_password_changes(): void
    {
        $watch = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.test'])->assertOk()->json('watch');
        $this->postJson('/api/v1/auth/password-reset-status', ['watch' => $watch])->assertOk()->assertExactJson(['status' => 'pending']);
        $this->postJson('/api/v1/auth/password-reset-status', ['watch' => str_repeat('0', 64)])->assertOk()->assertExactJson(['status' => 'expired']);
        $this->postJson('/api/v1/auth/password-reset-status', ['watch' => 'invalid'])->assertUnprocessable();
        $this->postJson('/api/v1/auth/reset-password', ['email' => $this->super->email, 'token' => $watch, 'password' => 'Replacement-password!123', 'password_confirmation' => 'Replacement-password!123'])->assertUnprocessable();
        $this->travel(11)->minutes();
        $this->postJson('/api/v1/auth/password-reset-status', ['watch' => $watch])->assertOk()->assertJsonPath('status', 'expired');
        $this->travelBack();
    }

    public function test_staff_may_belong_to_the_verified_college_office_without_becoming_a_college_officer(): void
    {
        $office = Department::create(['departmentCode' => 'CET-DEAN', 'departmentName' => 'Office of the Dean', 'collegeName' => 'CET',
            'collegeId' => $this->college->getKey(), 'unitType' => 'college_office', 'ownershipVerified' => true, 'isActive' => true]);
        $this->postJson('/api/v1/users', $this->payload(['archiveResponsibility' => 'faculty_staff', 'archiveUnitIds' => [],
            'departmentId' => (string) $office->getKey()]))->assertCreated()->assertJsonPath('data.roleId', 3)->assertJsonPath('data.archiveResponsibility', 'faculty_staff');
    }
}
