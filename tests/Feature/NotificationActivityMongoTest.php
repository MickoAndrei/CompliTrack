<?php

namespace Tests\Feature;

use App\Models\Audit;
use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Notification;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use MongoDB\BSON\ObjectId;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class NotificationActivityMongoTest extends TestCase
{
    use \Tests\Support\ConfiguresPilotRegistry;
    private ?string $databaseName = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') {
            $this->markTestSkipped('Uses an isolated MongoDB database.');
        }
        $this->databaseName = 'complitrack_attention_test_'.bin2hex(random_bytes(5));
        config(['database.connections.mongodb.database' => $this->databaseName]);
        DB::purge('mongodb');
        $database = DB::connection('mongodb')->getMongoDB();
        $this->assertSame($this->databaseName, $database->getDatabaseName());
        $database->selectCollection('notifications')->createIndex(['dedupeKey' => 1], ['unique' => true, 'sparse' => true]);
    }

    protected function tearDown(): void
    {
        if ($this->databaseName) {
            $database = DB::connection('mongodb')->getMongoDB();
            if ($database->getDatabaseName() === $this->databaseName && str_starts_with($this->databaseName, 'complitrack_attention_test_')) {
                $database->drop();
            }
            DB::purge('mongodb');
        }
        parent::tearDown();
    }

    private function account(int $role = 3, string $name = 'Inbox user'): User
    {
        return User::create(['fullName' => $name, 'email' => bin2hex(random_bytes(5)).'@example.test',
            'roleId' => $role, 'administrativeScopes' => $role === 1 ? [['level' => 'university', 'organizationId' => 'ustp']] : [], 'isActive' => true, 'password' => Hash::make('Attention-test-password-123!')]);
    }

    public function test_push_jobs_target_only_registered_recipients_and_skip_duplicate_notifications(): void
    {
        config(['services.fcm.project_id' => 'test', 'services.fcm.credentials' => 'unused']);
        \Illuminate\Support\Facades\Queue::fake();
        $recipient = $this->account();
        $other = $this->account();
        $installations = app(\App\Services\PushInstallations::class);
        $fid = 'c'.str_repeat('a', 21);
        $installations->register($fid, (string) $recipient->getKey(), 'signed-in-session');
        $installations->register('c'.str_repeat('b', 21), (string) $other->getKey(), 'other-session');
        $service = app(\App\Services\NotificationDispatchService::class);

        $notification = $service->persist($recipient->getKey(), 'test:push', 'general', 'Update', 'Private message');
        $service->persist($recipient->getKey(), 'test:push', 'general', 'Update', 'Private message');

        \Illuminate\Support\Facades\Queue::assertPushedOn('push', \App\Jobs\SendNotificationPush::class,
            fn ($job) => $job->fid === $fid && $job->notificationId === (string) $notification->getKey());
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendNotificationPush::class, 1);

        $installations->forgetSession((string) $recipient->getKey(), 'signed-in-session');
        $service->persist($recipient->getKey(), 'test:after-signout', 'general', 'Update', 'Private message');
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendNotificationPush::class, 1);
    }

    public function test_push_worker_skips_old_sessions_when_a_phone_switches_accounts(): void
    {
        config(['services.fcm.project_id' => 'test', 'services.fcm.credentials' => 'unused']);
        \Illuminate\Support\Facades\Queue::fake();
        $first = (string) $this->account()->getKey();
        $second = (string) $this->account()->getKey();
        $phone = 'c'.str_repeat('a', 21);
        $devices = app(\App\Services\PushInstallations::class);
        $service = app(\App\Services\NotificationDispatchService::class);
        $devices->register($phone, $first, 'first-session');
        $service->persist($first, 'push:first', 'general', 'First', 'Private');
        $devices->register($phone, $second, 'second-session');
        $service->persist($second, 'push:second', 'general', 'Second', 'Old session');
        $devices->register($phone, $second, 'refreshed-session');
        $devices->forgetSession($first, 'first-session');
        $devices->forgetSession($second, 'second-session');
        $current = $service->persist($second, 'push:current', 'general', 'Current', 'New session');

        $sender = $this->createMock(\App\Services\FirebaseMessaging::class);
        $sender->expects($this->once())->method('send')->with($phone,
            $this->callback(fn ($notice) => (string) $notice->getKey() === (string) $current->getKey())
        )->willReturn(true);
        $jobs = \Illuminate\Support\Facades\Queue::pushed(\App\Jobs\SendNotificationPush::class);
        $this->assertCount(3, $jobs);
        foreach ($jobs as $job) {
            $job->handle($sender);
        }
    }

    public function test_every_role_can_open_its_notification_page_and_read_its_inbox(): void
    {
        foreach (['super-admin', 'admin', 'auditor', 'auditee'] as $role => $portal) {
            $user = $this->account($role);
            $page = $this->actingAs($user)->get('/'.$portal.'/notifications')->assertOk()
                ->assertSee('notification-inbox')->assertSee('No notifications in your inbox');
            if ($role <= 1) {
                $page->assertSee('broadcast-trigger');
            } else {
                $page->assertDontSee('broadcast-trigger');
            }
            if ($role === 1) {
                $page->assertSee("setNotificationStatus('sent')", false);
            } else {
                $page->assertDontSee("setNotificationStatus('sent')", false);
            }

            $this->getJson('/api/v1/notifications?includeSummary=1')->assertOk()
                ->assertJsonPath('meta.total', 0)->assertJsonPath('meta.unreadCount', 0);

            $notice = Notification::create([
                'recipientUserId' => $user->getKey(), 'title' => 'Inbox update', 'type' => 'general', 'isRead' => false,
            ]);
            $this->getJson('/api/v1/notifications?includeSummary=1')->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('meta.unreadCount', 1)
                ->assertJsonPath('data.0._id', (string) $notice->getKey());
        }
    }

    public function test_broadcast_delivers_to_active_department_auditors_and_auditees_only(): void
    {
        $department = Department::create(['departmentName' => 'Information Technology', 'collegeName' => 'CET', 'isActive' => true, 'unitType' => 'academic_department']);
        $other = Department::create(['departmentName' => 'Other department', 'collegeName' => 'CET', 'isActive' => true, 'unitType' => 'academic_department']);
        $this->configurePilotRegistry([$department, $other]);
        $recipients = [];
        foreach ([2, 3] as $role) {
            foreach ([new ObjectId((string) $department->getKey()), (string) $department->getKey()] as $reference) {
                $user = $this->account($role);
                $user->forceFill(['departmentId' => $reference])->save();
                $recipients[] = (string) $user->getKey();
            }
            $inactive = $this->account($role);
            $inactive->forceFill(['departmentId' => $department->getKey(), 'isActive' => false])->save();
            $foreign = $this->account($role);
            $foreign->forceFill(['departmentId' => $other->getKey(), 'assignedDepartmentIds' => [$department->getKey()]])->save();
        }
        foreach ([0, 1] as $role) {
            $sender = $this->account($role);
            $sender->forceFill(['departmentId' => $department->getKey()])->save();
            $this->actingAs($sender)->postJson('/api/v1/notifications/broadcast', [
                'departmentId' => (string) $department->getKey(), 'message' => '  Department announcement  ',
            ])->assertCreated()->assertJsonPath('recipientCount', 4)->assertJsonPath('departmentName', 'Information Technology');
            $notices = Notification::where('senderUserId', new ObjectId((string) $sender->getKey()))->get();
            $this->assertEqualsCanonicalizing($recipients, $notices->map(fn ($notice) => (string) $notice->recipientUserId)->all());
            $this->assertSame(['Department announcement'], $notices->pluck('message')->unique()->values()->all());
        }
        $auditor = User::findOrFail($recipients[0]);
        $this->actingAs($auditor)->getJson('/api/v1/notifications?type=admin_broadcast')->assertOk()->assertJsonPath('meta.total', 2);
        $this->postJson('/api/v1/notifications/broadcast', ['departmentId' => (string) $department->getKey(), 'message' => 'Not allowed'])->assertForbidden();
    }

    public function test_broadcast_options_report_unregistered_cluster_without_exposing_recipients(): void
    {
        $department = Department::create(['departmentName' => 'Engineering', 'unitType' => 'academic_department', 'isActive' => true]);
        $this->configurePilotRegistry([$department]);
        $recipient = $this->account(2);
        $recipient->forceFill(['departmentId' => $department->getKey()])->save();
        $atl = $this->account(1);
        $atl->forceFill([
            'archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => 'legacy-cluster',
            'administrativeScopes' => [],
        ])->save();

        $endpoint = '/api/v1/notifications/broadcast-options';
        $this->actingAs($atl)->getJson($endpoint)->assertOk()
            ->assertJsonPath('departmentUnavailableReason', 'cluster_assignment_required')
            ->assertJsonCount(0, 'departments')->assertJsonCount(0, 'users');
        $this->postJson('/api/v1/notifications/broadcast', [
            'departmentId' => (string) $department->getKey(), 'message' => 'Outside scope',
        ])->assertNotFound();

        $atl->update(['administrativeScopes' => [['level' => 'unit', 'organizationId' => (string) $department->getKey()]]]);
        $this->getJson($endpoint)->assertOk()
            ->assertJsonPath('departmentUnavailableReason', null)
            ->assertJsonPath('departments.0.id', (string) $department->getKey())
            ->assertJsonPath('users.0.id', (string) $recipient->getKey());
    }

    public function test_registered_cluster_assignment_restores_atl_broadcast_options(): void
    {
        config(['organization.institutionalGovernanceEnabled' => false]);
        $super = $this->account(0);
        $atl = $this->account(1);
        $atl->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => 'legacy-cluster', 'administrativeScopes' => []]);
        $department = Department::create(['departmentName' => 'Engineering', 'unitType' => 'academic_department', 'isActive' => true]);
        $college = $this->configurePilotRegistry([$department]);
        $recipient = $this->account(2);
        $recipient->update(['departmentId' => $department->getKey()]);

        $this->actingAs($super)->postJson('/api/v1/organizations', [
            'level' => 'cluster', 'name' => 'Test Cluster', 'code' => 'TEST-CLUSTER',
        ])->assertCreated();
        $clusterId = (string) \App\Models\IqaCluster::where('code', 'TEST-CLUSTER')->firstOrFail()->getKey();
        $this->postJson('/api/v1/organizations', [
            'level' => 'campus', 'name' => 'Test Campus', 'code' => 'TEST-CAMPUS', 'campusType' => 'major',
        ])->assertCreated();
        $campusId = (string) \App\Models\Campus::where('campusKey', 'test-campus')->firstOrFail()->getKey();
        $this->patchJson('/api/v1/organizations/campus/'.$campusId, ['clusterId' => $clusterId])->assertOk();
        $college->update(['campusId' => new ObjectId($campusId)]);
        $this->getJson('/api/v1/users/options')->assertOk()->assertJsonPath('options.clusters.0.id', $clusterId);
        $this->patchJson('/api/v1/users/'.$atl->getKey(), ['archiveCluster' => $clusterId])
            ->assertOk()->assertJsonPath('data.roleId', 1)->assertJsonPath('data.archiveCluster', $clusterId);
        $this->actingAs($atl->fresh())->getJson('/api/v1/notifications/broadcast-options')->assertOk()
            ->assertJsonPath('departments.0.id', (string) $department->getKey())
            ->assertJsonPath('users.0.id', (string) $recipient->getKey());
    }

    public function test_super_admin_broadcast_targets_the_current_phone_account_only_when_selected(): void
    {
        config(['services.fcm.project_id' => 'test', 'services.fcm.credentials' => 'unused']);
        \Illuminate\Support\Facades\Queue::fake();
        $department = Department::create(['departmentName' => 'Engineering', 'collegeName' => 'CET', 'isActive' => true, 'unitType' => 'academic_department']);
        $this->configurePilotRegistry([$department]);
        $admin = $this->account(0);
        $atl = $this->account(1);
        $auditor = $this->account(2);
        $auditor->forceFill(['departmentId' => $department->getKey()])->save();
        $otherAdminId = (string) $this->account(0)->getKey();
        $auditeeId = (string) $this->account(3)->getKey();
        $this->account(3)->forceFill(['isActive' => false])->save();
        $phone = 'c'.str_repeat('a', 21);
        $atlId = (string) $atl->getKey();
        $auditorId = (string) $auditor->getKey();
        $devices = app(\App\Services\PushInstallations::class);
        $devices->register($phone, $auditorId, 'old-session');
        $devices->register($phone, $atlId, 'current-session');
        $endpoint = '/api/v1/notifications/broadcast';
        $form = fn ($audience, $ids) => [
            'submissionId' => (string) \Illuminate\Support\Str::uuid(), 'title' => 'Review',
            'departmentId' => 'all', 'priority' => 'High', 'audience' => $audience,
            'recipientIds' => $ids, 'what' => 'Review records.', 'how' => 'Upload evidence.',
            'noSchedule' => true, 'locationType' => 'Not Applicable',
        ];
        $this->actingAs($atl)->getJson($endpoint.'-options')->assertJsonPath('atlAdmins', []);
        $this->postJson($endpoint, $form('atl', [$atlId]))->assertForbidden();
        $this->postJson($endpoint, $form('everyone', [$atlId]))->assertForbidden();
        $this->actingAs($admin)->getJson($endpoint.'-options')->assertJsonPath('atlAdmins.0.id', $atlId)
            ->assertJsonCount(4, 'allUserIds');
        $this->postJson($endpoint, $form('all', [$auditorId]))->assertCreated()->assertJsonPath('queuedPushCount', 0);
        $this->postJson($endpoint, $form('atl', [$atlId]))->assertCreated()->assertJsonPath('queuedPushCount', 1);
        $this->postJson($endpoint, $form('everyone', [$atlId, $auditorId]))->assertJsonValidationErrors('recipientIds');
        $this->postJson($endpoint, $form('everyone', [$atlId, $auditorId, $otherAdminId, $auditeeId]))->assertCreated()->assertJsonPath('recipientCount', 4)->assertJsonPath('queuedPushCount', 1);
        $this->postJson($endpoint, $form('specific', [$atlId]))->assertCreated()->assertJsonPath('queuedPushCount', 1);
        $this->actingAs($atl)->getJson('/api/v1/notifications?status=unread')->assertJsonPath('meta.total', 3);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendNotificationPush::class, 3);
    }

    public function test_structured_broadcast_validates_recipients_and_retries_without_resetting_read_status(): void
    {
        $department = Department::create(['departmentName' => 'Engineering', 'collegeName' => 'CET', 'isActive' => true, 'unitType' => 'academic_department']);
        $this->configurePilotRegistry([$department]);
        $sender = $this->account(1);
        $recipient = $this->account(2);
        $recipient->forceFill(['departmentId' => $department->getKey()])->save();
        config(['services.fcm.project_id' => 'test', 'services.fcm.credentials' => 'unused']);
        \Illuminate\Support\Facades\Queue::fake();
        $fid = 'c'.str_repeat('a', 21);
        app(\App\Services\PushInstallations::class)->register($fid, (string) $recipient->getKey(), 'recipient-session');
        app(\App\Services\PushInstallations::class)->register('c'.str_repeat('b', 21), (string) $sender->getKey(), 'sender-session');
        $payload = [
            'submissionId' => (string) \Illuminate\Support\Str::uuid(), 'title' => 'Records review',
            'departmentId' => (string) $department->getKey(), 'priority' => 'High', 'audience' => 'auditors',
            'recipientIds' => [(string) $recipient->getKey()], 'what' => 'Review records.', 'how' => 'Upload the evidence.',
            'noSchedule' => false, 'startDate' => '2026-12-10', 'startTime' => '09:00', 'endTime' => '12:00',
            'locationType' => 'Hybrid', 'location' => 'Conference room',
        ];
        $endpoint = '/api/v1/notifications/broadcast';
        $this->actingAs($sender)->getJson($endpoint.'-options')->assertOk()->assertJsonPath('allDepartments', false)
            ->assertJsonPath('users.0.id', (string) $recipient->getKey());
        $this->postJson($endpoint, array_merge($payload, ['departmentId' => 'all']))->assertForbidden();
        $this->postJson($endpoint, array_merge($payload, ['endTime' => '08:00']))->assertJsonValidationErrors('endTime');
        $this->postJson($endpoint, array_merge($payload, ['recipientIds' => [(string) $sender->getKey()]]))->assertJsonValidationErrors('recipientIds');
        $this->postJson($endpoint, $payload)->assertCreated()->assertJsonPath('recipientCount', 1)
            ->assertJsonPath('queuedPushCount', 1);
        $notice = Notification::firstOrFail();
        \Illuminate\Support\Facades\Queue::assertPushedOn(
            'push',
            \App\Jobs\SendNotificationPush::class,
            fn ($job) => $job->fid === $fid && $job->notificationId === (string) $notice->getKey(),
        );
        $this->actingAs($recipient)->patchJson('/api/v1/notifications/'.$notice->getKey().'/read')->assertOk()
            ->assertJsonPath('data.announcement.details.what', 'Review records.')->assertJsonPath('data.announcement.priority', 'High');
        $this->actingAs($sender)->postJson($endpoint, $payload)->assertOk()->assertJsonPath('queuedPushCount', 1);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendNotificationPush::class, 1);
        $this->assertSame(1, Notification::count());
        $this->assertTrue($notice->fresh()->isRead);
        $this->assertSame(1, AuditLog::where('action', 'Sent broadcast notification')->count());

        $sent = '/api/v1/notifications?status=sent';
        $this->getJson($sent.'&search=Upload')->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.title', 'Records review')
            ->assertJsonPath('data.0.isSent', true)
            ->assertJsonPath('data.0.recipientCount', 1)
            ->assertJsonPath('data.0.announcement.details.what', 'Review records.')
            ->assertJsonMissingPath('data.0.form');
        $this->getJson($sent.'&search=Missing')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($this->account(1))->getJson($sent)->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($recipient)->getJson($sent)->assertForbidden();

        app(\App\Services\PushInstallations::class)->forgetSession((string) $recipient->getKey(), 'recipient-session');
        $superAdmin = $this->account(0);
        $this->actingAs($superAdmin)->getJson($endpoint.'-options')->assertOk()->assertJsonPath('allDepartments', true);
        $this->postJson($endpoint, array_merge($payload, [
            'departmentId' => 'all', 'audience' => 'specific', 'noSchedule' => true,
            'locationType' => 'Not Applicable',
        ]))->assertCreated()->assertJsonPath('queuedPushCount', 0)
            ->assertJsonPath('message', 'Sent to 1 inbox in All Departments/Offices. No phone alerts queued.');
        $this->actingAs($recipient)->getJson('/api/v1/notifications?status=unread')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.announcement.details.when', 'No specific schedule')
            ->assertJsonPath('data.0.announcement.details.where', 'Not Applicable');
    }

    public function test_existing_qms_notification_links_open_documents_without_restoring_archive_routes(): void
    {
        $user = $this->account();
        $notice = $this->notification($user, ['destination' => '/auditee/archives?unit=example']);
        $this->actingAs($user)->getJson('/api/v1/notifications/'.$notice->getKey())->assertOk()
            ->assertJsonPath('data.destination', '/api/v1/notifications/'.$notice->getKey().'/open');
        $this->get('/api/v1/notifications/'.$notice->getKey().'/open')->assertRedirect('/auditee/documents?unit=example');
        $this->get('/auditee/archives')->assertNotFound();
    }

    private function notification(User $user, array $attributes = []): Notification
    {
        return Notification::create(array_merge(['recipientUserId' => $user->getKey(), 'type' => 'evidence_submitted',
            'title' => 'Evidence ready for review', 'message' => 'A response is ready for your review.', 'isRead' => false], $attributes));
    }

    public function test_count_only_uses_the_same_recipient_and_unread_scope_for_every_role(): void
    {
        foreach ([0, 1, 2, 3] as $role) {
            $user = $this->account($role);
            $this->notification($user);
            $this->notification($user, ['isRead' => true]);
            $this->notification($user, ['isCleared' => true]);

            $this->actingAs($user)->getJson('/api/v1/notifications?unread=1&countOnly=1')
                ->assertOk()->assertJsonPath('meta.total', 1)->assertJsonCount(0, 'data');
        }
    }

    public function test_inbox_filters_search_pages_and_details_are_recipient_only(): void
    {
        $alice = $this->account();
        $bob = $this->account();
        $unread = $this->notification($alice);
        $read = $this->notification($alice, ['isRead' => true, 'title' => 'Audit accepted']);
        $foreign = $this->notification($bob, ['title' => 'Private update']);
        $this->actingAs($alice)->getJson('/api/v1/notifications?includeSummary=1&perPage=1')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.lastPage', 2)->assertJsonPath('meta.unreadCount', 1)->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/notifications?status=unread')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0._id', (string) $unread->getKey());
        $this->getJson('/api/v1/notifications?status=read')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0._id', (string) $read->getKey());
        $this->getJson('/api/v1/notifications?search=accepted')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/notifications?search=.*')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/notifications/'.$unread->getKey())->assertOk()->assertJsonPath('data.category', 'Evidence');
        $this->getJson('/api/v1/notifications/'.$foreign->getKey())->assertNotFound();
        $this->getJson('/api/v1/notifications/'.$foreign->getKey().'/open')->assertNotFound();
        $this->patchJson('/api/v1/notifications/'.$foreign->getKey().'/read')->assertNotFound();
        $this->getJson('/api/v1/notifications?status=invalid')->assertUnprocessable();
    }

    public function test_read_actions_preserve_other_inboxes_and_existing_audit_history(): void
    {
        $alice = $this->account();
        $bob = $this->account();
        $notice = $this->notification($alice);
        $other = $this->notification($bob);
        $log = AuditLog::create(['action' => 'Uploaded archive evidence', 'entityType' => 'archive_document']);
        $before = $log->toArray();
        $this->actingAs($alice)->patchJson('/api/v1/notifications/'.$notice->getKey().'/read')->assertOk();
        $this->patchJson('/api/v1/notifications/'.$notice->getKey().'/read')->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'Read notification')->count());
        $this->notification($alice);
        $this->patchJson('/api/v1/notifications/read-all')->assertOk();
        $this->assertSame(0, Notification::where('recipientUserId', new ObjectId((string) $alice->getKey()))->where('isRead', false)->count());
        $this->assertFalse($other->fresh()->isRead);
        $this->assertEquals($before, $log->fresh()->toArray());
        $this->assertSame(3, Notification::count());
        $this->patchJson('/api/v1/notifications/clear-all')->assertOk();
        $this->getJson('/api/v1/notifications?excludeCleared=1')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.total', 0);
        $this->actingAs($bob)->getJson('/api/v1/notifications?excludeCleared=1')->assertOk()->assertJsonPath('meta.total', 1);
        $this->actingAs($alice);
        $this->patchJson('/api/v1/logs/'.$log->getKey(), ['action' => 'Tampered'])->assertStatus(405);
        $this->deleteJson('/api/v1/logs/'.$log->getKey())->assertStatus(405);
        $this->assertEquals($before, $log->fresh()->toArray());
    }

    public function test_clear_persists_for_every_role_and_new_notifications_still_arrive(): void
    {
        foreach ([0, 1, 2, 3] as $role) {
            $user = $this->account($role);
            $this->notification($user);
            $this->notification($user, ['isRead' => true]);
            $this->actingAs($user)->patchJson('/api/v1/notifications/clear-all')->assertOk();
            $this->getJson('/api/v1/notifications?includeSummary=1')->assertOk()
                ->assertJsonPath('meta.total', 0)->assertJsonPath('meta.unreadCount', 0)->assertJsonCount(0, 'data');
            $new = $this->notification($user);
            $this->getJson('/api/v1/notifications?includeSummary=1')->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('meta.unreadCount', 1)
                ->assertJsonPath('data.0._id', (string) $new->getKey());
        }
    }

    public function test_open_related_record_rechecks_assignment_and_rejects_external_targets(): void
    {
        $auditor = $this->account(2);
        $department = Department::create(['departmentName' => 'Inbox department', 'collegeName' => 'CET', 'isActive' => true]);
        $this->configurePilotRegistry([$department]);
        $auditor->update(['assignedDepartmentIds' => [$department->getKey()]]);
        $audit = Audit::create(['auditorId' => $auditor->getKey(), 'departmentId' => $department->getKey(), 'status' => 'draft']);
        $notice = $this->notification($auditor, ['dedupeKey' => 'audit:'.$audit->getKey().':assigned']);
        $this->actingAs($auditor)->get('/api/v1/notifications/'.$notice->getKey().'/open')->assertRedirect('/audits/'.$audit->getKey());
        $audit->update(['auditorId' => $this->account(2)->getKey()]);
        $this->getJson('/api/v1/notifications/'.$notice->getKey().'/open')->assertNotFound();
        foreach (['https://example.org/', '//example.org/', '/\\example.org/', '/super-admin/settings', '/audits/../super-admin/settings'] as $destination) {
            $unsafe = $this->notification($auditor, ['destination' => $destination]);
            $this->getJson('/api/v1/notifications/'.$unsafe->getKey())->assertOk()->assertJsonPath('data.destination', '/api/v1/notifications/'.$unsafe->getKey().'/open');
            $this->getJson('/api/v1/notifications/'.$unsafe->getKey().'/open')->assertNotFound();
        }
    }

    public function test_notification_destination_resolution_for_all_roles_and_types(): void
    {
        $auditee = $this->account(3);
        $auditor = $this->account(2);
        $admin = $this->account(1);
        $unit = Department::create(['departmentName' => 'Request unit', 'isActive' => true, 'unitType' => 'academic_department']);
        $auditee->forceFill(['departmentId' => $unit->getKey()])->save();
        $requestId = (string) \Illuminate\Support\Str::uuid();
        $audit = Audit::create(['auditCode' => 'IQA-2026-0042', 'title' => 'Evidence deep link test',
            'departmentId' => $unit->getKey(), 'auditorId' => $auditor->getKey(), 'reviewerId' => $admin->getKey(), 'status' => 'ready',
            'evidenceRequests' => [['id' => $requestId, 'auditeeId' => (string) $auditee->getKey(), 'status' => 'requested', 'description' => 'Exact request']]]);
        $evidenceNotice = $this->notification($auditee, ['type' => 'evidence_requested', 'dedupeKey' => 'request:'.$requestId,
            'destination' => '/auditee/evidence-requests#request-'.$requestId]);
        $this->actingAs($auditee)->getJson('/api/v1/notifications/'.$evidenceNotice->getKey())
            ->assertOk()
            ->assertJsonPath('data.destination', '/api/v1/notifications/'.$evidenceNotice->getKey().'/open');
        $this->get('/api/v1/notifications/'.$evidenceNotice->getKey().'/open')
            ->assertRedirect('/auditee/evidence-requests?auditId='.$audit->getKey().'&requestId='.$requestId);
        $this->assertTrue($evidenceNotice->fresh()->isRead);
        $requestPage = '/auditee/evidence-requests?'.http_build_query(['auditId' => (string) $audit->getKey(), 'requestId' => $requestId]);
        $this->get($requestPage)->assertOk()->assertSee('data-initial-request', false)->assertSee($requestId);
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get($requestPage)
            ->assertOk()->assertSee('data-evidence-detail', false)->assertSee('Exact request');
        $this->getJson('/api/v1/notifications?includeSummary=1')->assertOk()
            ->assertJsonPath('meta.actionRequiredCount', 1);
        $this->getJson('/api/v1/notifications?actionRequired=1')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.actionRequired', true);

        $resultNotice = $this->notification($auditee, ['type' => 'audit_result_shared']);
        $this->actingAs($auditee)->get('/api/v1/notifications/'.$resultNotice->getKey().'/open')
            ->assertRedirect('/auditee/my-findings');

        $auditorNotice = $this->notification($auditor, ['type' => 'corrective_evidence_submitted']);
        $this->actingAs($auditor)->get('/api/v1/notifications/'.$auditorNotice->getKey().'/open')
            ->assertRedirect('/auditor/corrective-actions');

        $adminNotice = $this->notification($admin, ['type' => 'corrective_action_created']);
        $this->actingAs($admin)->get('/api/v1/notifications/'.$adminNotice->getKey().'/open')
            ->assertRedirect('/admin/compliance-records');
    }

    public function test_audit_plan_published_notification_redirects_to_audit_plans(): void
    {
        $admin = $this->account(1);
        $auditee = $this->account(3);

        $adminNotice = $this->notification($admin, ['type' => 'audit_plan_published', 'title' => 'Audit plan published']);
        $this->actingAs($admin)->getJson('/api/v1/notifications/'.$adminNotice->getKey())
            ->assertOk()
            ->assertJsonPath('data.destination', '/api/v1/notifications/'.$adminNotice->getKey().'/open');
        $this->get('/api/v1/notifications/'.$adminNotice->getKey().'/open')
            ->assertRedirect('/audit-plans');

        $auditeeNotice = $this->notification($auditee, ['type' => 'audit_plan_published', 'title' => 'Audit plan published']);
        $this->actingAs($auditee)->get('/api/v1/notifications/'.$auditeeNotice->getKey().'/open')
            ->assertRedirect('/auditee/dashboard');
    }

    public function test_log_filters_support_legacy_records_and_authorized_real_counts(): void
    {
        $super = $this->account(0, 'Log Reviewer');
        foreach ([['Uploaded archive evidence', 'archive_document'], ['Updated QMS document permissions', 'archive_document'], ['Assigned audit', 'audit'], ['Reset password via web', 'user']] as [$action, $type]) {
            AuditLog::create(['action' => $action, 'entityType' => $type, 'userId' => $super->getKey(), 'userName' => 'Log Reviewer']);
        }
        $request = Request::create('/api/v1/logs');
        $request->setUserResolver(fn () => $super);
        app(AuditLogService::class)->record($request, 'Access denied', 'security', outcome: 'denied');
        app(AuditLogService::class)->record($request, 'Reset password via web', 'user', $super->getKey());
        $this->actingAs($super)->getJson('/api/v1/logs?includeSummary=1&perPage=2')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.lastPage', 1)->assertJsonPath('summary.activities', 2)
            ->assertJsonPath('summary.security', 1)->assertJsonPath('summary.denied', 1);
        foreach (['authentication', 'security'] as $category) {
            $this->getJson('/api/v1/logs?category='.$category)->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.category', $category);
        }
        foreach (['documents', 'permissions', 'audits'] as $category) { $this->getJson('/api/v1/logs?category='.$category)->assertJsonPath('meta.total', 0); }
        $this->getJson('/api/v1/logs?outcome=success')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/logs?outcome=denied')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/logs?actor=Reviewer&userId='.$super->getKey())->assertJsonPath('meta.total', 2);
        $this->getJson('/api/v1/logs?actor=.*')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/logs?category=invalid')->assertUnprocessable();
        $this->getJson('/api/v1/logs?outcome=invalid')->assertUnprocessable();
        $this->getJson('/api/v1/logs?startDate=2026-11-10&endDate=2026-11-01')->assertUnprocessable();
    }

    public function test_log_details_are_read_only_role_scoped_and_exclude_sensitive_fields(): void
    {
        $super = $this->account(0);
        $log = new AuditLog(['action' => 'Viewed QMS document metadata', 'entityType' => 'archive_document']);
        $log->forceFill(['token' => 'secret-token', 'password' => 'secret-password', 'payload' => ['documentText' => 'protected-qms-content'], 'userAgent' => 'secret-header'])->save();
        $this->actingAs($super)->getJson('/api/v1/logs/'.$log->getKey())->assertNotFound();
        $request = Request::create('/api/v1/logs'); $request->setUserResolver(fn () => $super);
        app(AuditLogService::class)->record($request, 'Signed in', 'authentication', $super->getKey());
        $technical = AuditLog::where('action', 'Signed in')->where('domain', 'system')->firstOrFail();
        $response = $this->getJson('/api/v1/logs/'.$technical->getKey())->assertOk();
        foreach (['secret-token', 'secret-password', 'protected-qms-content', 'secret-header'] as $secret) {
            $response->assertDontSee($secret);
            $this->getJson('/api/v1/logs')->assertDontSee($secret);
        }
        foreach ([1, 2, 3] as $role) {
            $this->actingAs($this->account($role))->getJson('/api/v1/logs')->assertForbidden();
            $this->getJson('/api/v1/logs/'.$log->getKey())->assertForbidden();
            $this->get('/super-admin/logs')->assertForbidden();
        }
        $this->assertSame('Viewed QMS document metadata', $log->fresh()->action);
        $this->assertGreaterThanOrEqual(9, AuditLog::where('outcome', 'denied')->count());
    }

    public function test_technical_log_scope_filters_search_details_counts_and_csv(): void
    {
        $super = $this->account(0, 'Scoped Reviewer');
        $request = Request::create('/api/v1/logs'); $request->setUserResolver(fn () => $super);
        app(AuditLogService::class)->record($request, 'Signed in', 'authentication', $super->getKey());
        $business = AuditLog::create(['domain' => 'document', 'action' => 'Viewed QMS document metadata', 'entityType' => 'archive_document', 'userName' => 'Secret CAR reference']);
        $ambiguous = AuditLog::create(['action' => 'Signed in', 'entityType' => 'authentication', 'userName' => 'Legacy actor']);
        $forged = AuditLog::create(['domain' => 'system', 'action' => 'Viewed QMS document metadata', 'entityType' => 'archive_document', 'userName' => 'Secret document']);
        $this->actingAs($super)->getJson('/api/v1/logs?includeSummary=1&search=Scoped')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('summary.activities', 1);
        $this->getJson('/api/v1/logs?search=Secret')->assertOk()->assertJsonPath('meta.total', 0);
        foreach ([$business, $ambiguous, $forged] as $hidden) {
            $this->getJson('/api/v1/logs/'.$hidden->getKey())->assertNotFound();
        }
        $csv = $this->get('/api/v1/logs/export?category=authentication')->assertOk()->streamedContent();
        $this->assertStringContainsString('Signed in', $csv);
        $this->assertStringNotContainsString('Secret', $csv);
        $this->assertStringNotContainsString('Legacy actor', $csv);
        $this->assertNotNull($business->fresh());
    }

    public function test_authentication_events_record_results_without_credentials(): void
    {
        $user = $this->account();
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'Attention-test-password-123!'])->assertOk();
        $this->assertSame(1, AuditLog::where('action', 'Signed in')->where('category', 'authentication')->count());
        $this->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => 'incorrect-secret'])->assertUnauthorized();
        $this->assertSame(1, AuditLog::where('outcome', 'failed')->count());
        $encoded = AuditLog::all()->toJson();
        foreach (['Attention-test-password-123!', 'incorrect-secret', $user->email] as $secret) {
            $this->assertStringNotContainsString($secret, $encoded);
        }
    }

    public function test_additive_index_installer_is_idempotent_and_preserves_records(): void
    {
        $notice = $this->notification($this->account());
        $before = $notice->toArray();
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $process = new Process([PHP_BINARY, 'scripts/apply-attention-indexes.php'], base_path(), [
                // The child must use this test's connection even when .env selects a named target.
                'MONGODB_ACTIVE_ENVIRONMENT' => 'local',
                'MONGODB_LOCAL_URI' => config('database.connections.mongodb.dsn'),
                'MONGODB_LOCAL_DATABASE' => $this->databaseName,
                'MONGODB_DATABASE' => $this->databaseName,
                'MONGODB_LOCAL_DATABASE' => $this->databaseName,
                'MONGODB_REMOTE_DATABASE' => $this->databaseName,
            ]);
            $process->setTimeout(30);
            $process->mustRun();
            $this->assertStringContainsString('audit_logs_category_outcome_created', $process->getOutput());
        }
        $indexes = iterator_to_array(DB::connection('mongodb')->getMongoDB()->selectCollection('notifications')->listIndexes());
        $this->assertContains('notifications_recipient_created_id', array_map(fn ($index) => $index->getName(), $indexes));
        $this->assertEquals($before, $notice->fresh()->toArray());
        $this->assertSame(1, Notification::count());
    }
}
