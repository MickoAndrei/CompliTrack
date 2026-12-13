<?php
namespace Tests\Feature;

use App\Models\{ArchiveDocument, Audit, College, ComplianceCheck, Department, QmsCategory, User};
use App\Services\{ArchiveEncryptionService, QmsArchiveMigration};
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\{DB, File};
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class QmsArchivesMongoTest extends TestCase
{
    use \Tests\Support\AuthorizesAuditPlan;
    private ?string $databaseName = null;
    private ?string $directory = null;

    public function test_cycle_sync_preserves_a_user_owned_root_with_the_cycle_name(): void
    {
        $this->migrate();
        $unit = $this->units()->first();
        $folder = QmsCategory::create(['collegeId' => $unit->collegeId, 'name' => config('qms.currentAuditCycle'),
            'code' => 'USER-CYCLE-NAME', 'normalizedName' => mb_strtolower(config('qms.currentAuditCycle')), 'parentId' => null, 'isActive' => true, 'userManaged' => true,
            'folderPolicy' => 'department', 'classification' => 'department', 'createdByUserId' => new ObjectId()]);
        (require database_path('migrations/2026_11_16_190000_index_manual_qms_repository_folders.php'))->up();
        $before = $folder->fresh()->getAttributes();
        app(\App\Services\QmsCycleRepository::class)->sync();
        $this->assertEquals($before, $folder->fresh()->getAttributes());
        $root = QmsCategory::where('cycleRoot', true)->where('cycleKey', config('qms.currentAuditCycle'))->firstOrFail();
        $this->assertNotEquals((string) $folder->getKey(), (string) $root->getKey());
        $this->assertSame(0, app(\App\Services\QmsCycleRepository::class)->sync());
    }

    public function test_system_department_folders_reject_college_visibility(): void
    {
        $this->migrate(); $unit = $this->units()->first(); $owner = $this->leader($unit);
        $category = QmsCategory::where('unitType', 'academic_department')->whereNotNull('parentId')->firstOrFail();
        $category->forceFill(['classification' => 'department', 'userManaged' => false])->save();
        $document = $this->document($unit, $owner, ['categoryId' => $category->getKey()]);
        $this->actingAs($owner)->patchJson('/api/v1/documents/'.$document->getKey().'/permissions',
            ['visibility' => 'college', 'downloadAllowed' => false, 'accessUserIds' => []])->assertUnprocessable();
        $payload = ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(), 'categoryId' => (string) $category->getKey(),
            'title' => 'Restricted to department', 'visibility' => 'college', 'recordType' => 'digital-reference', 'documentReference' => 'TEST-REF'];
        $this->postJson('/api/v1/documents/upload', $payload)->assertUnprocessable();
        $this->postJson('/api/v1/documents/'.$document->getKey().'/versions', $payload)->assertUnprocessable();
    }
    public function test_cycle_repository_exposes_only_authorized_paths_and_atl_can_open_all_cycle_files(): void
    {
        $this->migrate(); $unit = $this->units()->first(); $other = $this->units()->last();
        $leader = $this->leader($unit);
        $auditor = $this->user($unit, 'faculty_staff', 2, ['assignedDepartmentIds' => [$unit->getKey()]]);
        $otherAuditor = $this->user($other, 'faculty_staff', 2, ['assignedDepartmentIds' => [$other->getKey()]]);
        $audit = Audit::create(['departmentId' => $unit->getKey(), 'auditorId' => $auditor->getKey(), 'reviewerId' => $leader->getKey(), 'status' => 'draft']);
        Audit::create(['departmentId' => $other->getKey(), 'auditorId' => $otherAuditor->getKey(), 'reviewerId' => $leader->getKey(), 'status' => 'draft']);
        (require database_path('migrations/2026_11_16_190000_index_manual_qms_repository_folders.php'))->up();
        $repository = app(\App\Services\QmsCycleRepository::class);
        $this->assertGreaterThan(0, $repository->sync());
        $this->assertSame(0, $repository->sync());
        $this->actingAs($leader);
        $all = collect($this->getJson('/api/v1/documents/tree')->assertOk()->json('repositoryFolders'));
        $root = $all->firstWhere('cycleRoot', true);
        $this->assertSame('Internal Quality Audit August 2026', $root['name']);
        $this->assertTrue($all->every(fn ($folder) => !$folder['navigationOnly']));
        $ownNotes = $all->first(fn ($folder) => $folder['name'] === 'Working Notes' && ($folder['auditAssignmentId'] ?? '') === (string) $audit->getKey());
        $private = $this->document($unit, $auditor, ['categoryId' => new ObjectId($ownNotes['_id']), 'visibility' => 'restricted']);
        $this->getJson('/api/v1/documents?categoryId='.$ownNotes['_id'])->assertOk()->assertJsonPath('data.0._id', (string) $private->getKey());
        $this->getJson('/api/v1/documents/'.$private->getKey())->assertOk();
        $uploaded = $this->post('/api/v1/documents/upload', ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(),
            'categoryId' => $ownNotes['_id'], 'title' => 'ATL workspace file', 'recordType' => 'file', 'visibility' => 'restricted',
            'copyAuthorized' => true, 'file' => UploadedFile::fake()->createWithContent('workspace.pdf', "%PDF-1.4\nWorkspace file")], ['Accept' => 'application/json'])
            ->assertCreated()->json('data._id');
        $this->get('/api/v1/documents/'.$uploaded.'/download')->assertOk()->assertContent("%PDF-1.4\nWorkspace file");
        $this->actingAs($auditor);
        $visible = collect($this->getJson('/api/v1/documents/tree')->assertOk()->json('repositoryFolders'));
        $this->assertNotNull($visible->firstWhere('_id', $root['_id']));
        $this->assertTrue($visible->firstWhere('_id', $root['_id'])['navigationOnly']);
        $this->assertNotNull($visible->firstWhere('workspaceRoot', true));
        $this->getJson('/api/v1/documents/'.$uploaded)->assertOk();
        $this->assertFalse($visible->contains(fn ($folder) => ($folder['auditorId'] ?? null) === (string) $otherAuditor->getKey()));
        $this->getJson('/api/v1/documents?categoryId='.$root['_id'])->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents?view=assigned&categoryId='.$ownNotes['_id'])->assertOk()->assertJsonCount(2, 'data')->assertJsonFragment(['_id' => (string) $private->getKey()]);
        $audit->update(['status' => 'revoked']);
        $this->actingAs($auditor->fresh())->getJson('/api/v1/documents/'.$private->getKey())->assertNotFound();
    }

    public function test_recent_contains_five_last_opened_files_for_the_current_user_and_rechecks_access(): void
    {
        $this->migrate(); $unit = $this->units()->first();
        $reader = $this->user($unit); $other = $this->user($unit);
        $this->actingAs($reader)->getJson('/api/v1/documents?view=recent')->assertOk()->assertJsonCount(0, 'data');
        $documents = [];
        for ($index = 0; $index < 7; $index++) {
            $document = $this->document($unit, $other, ['title' => 'Opened '.$index]);
            $documents[] = $document;
            (new \App\Models\AuditLog())->forceFill(['userId' => $reader->getKey(), 'entityType' => 'archive_document',
                'entityId' => $document->getKey(), 'action' => 'Opened ONLYOFFICE read-only view', 'outcome' => 'success',
                'createdAt' => now()->subMinutes(10 - $index)])->save();
        }
        // A recent upload and someone else's open must never enter this user's history.
        $unopened = $this->document($unit, $reader, ['title' => 'Never opened']);
        $this->getJson('/api/v1/documents/'.$unopened->getKey())->assertOk();
        $response = $this->getJson('/api/v1/documents?view=recent&page=3&perPage=100')->assertOk()
            ->assertJsonCount(5, 'data')->assertJsonPath('meta.lastPage', 1)->assertJsonPath('meta.currentPage', 1);
        $this->assertSame(['Opened 6','Opened 5','Opened 4','Opened 3','Opened 2'], array_column($response->json('data'), 'title'));
        $this->actingAs($other)->getJson('/api/v1/documents?view=recent')->assertOk()->assertJsonCount(0, 'data');
        $documents[6]->update(['visibility' => 'restricted']);
        $this->actingAs($reader)->getJson('/api/v1/documents?view=recent')->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.0.title', 'Opened 5');
    }

    public function test_super_admin_browses_current_and_past_audit_cycle_folders_without_files(): void
    {
        $this->migrate();
        $unit = $this->units()->first();
        $super = $this->user($unit, 'faculty_staff', 0);
        $past = QmsCategory::create(['collegeId' => $unit->collegeId, 'name' => 'Internal Quality Audit August 2025',
            'code' => 'PAST-CYCLE', 'folderPolicy' => 'administration', 'parentId' => null, 'isActive' => true]);
        QmsCategory::create(['collegeId' => $unit->collegeId, 'code' => 'PAST-CAMPUS', 'name' => 'Past campus', 'folderPolicy' => 'administration',
            'parentId' => $past->getKey(), 'isActive' => true]);
        $response = $this->actingAs($super)->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('canViewDocuments', false);
        $folders = collect($response->json('repositoryFolders'));
        $roots = $folders->filter(fn ($folder) => !$folder['parentId']);
        $this->assertCount(2, $roots);
        $this->assertSame(['Internal Quality Audit August 2026'], $roots->where('currentCycle', true)->pluck('name')->values()->all());
        $this->assertSame((string) $past->getKey(), $folders->firstWhere('name', 'Past campus')['parentId']);
        foreach ($folders as $folder) { $this->assertFalse($folder['permissions']['upload'] ?? false); }
        $this->getJson('/api/v1/documents?view=cycles')->assertOk()->assertJsonPath('meta.total', 0);
    }

    public function test_folder_file_uploads_link_only_authorized_findings_in_the_same_department(): void
    {
        $this->migrate();
        $unit = $this->units()->first(); $other = $this->units()->last();
        $owner = $this->user($unit, 'department_head');
        $auditor = $this->user($unit, 'department_head', 2, ['assignedDepartmentIds' => [$unit->getKey()]]);
        $check = ComplianceCheck::create(['checkCode' => 'FOLDER-CHECK', 'departmentId' => $unit->getKey(),
            'auditeeId' => $owner->getKey(), 'auditorId' => $auditor->getKey(), 'result' => 'non_compliant',
            'correctiveStatus' => 'open', 'referenceStandard' => 'ISO9001-9.2', 'linkedArchiveIds' => []]);
        $folder = QmsCategory::create(['code' => 'FOLDER-TEST', 'name' => 'Current upload folder', 'collegeId' => $unit->collegeId,
            'unitType' => $unit->unitType, 'isActive' => true, 'classification' => 'department']);
        $payload = ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(), 'categoryId' => (string) $folder->getKey(),
            'title' => 'Folder evidence', 'recordType' => 'file', 'visibility' => 'owner', 'copyAuthorized' => true,
            'checkId' => (string) $check->getKey()];
        $upload = fn (array $data) => $this->post('/api/v1/documents/upload', $data + [
            'file' => UploadedFile::fake()->createWithContent('evidence.pdf', "%PDF-1.4\nFolder evidence")], ['Accept' => 'application/json']);
        foreach ([$owner, $auditor] as $actor) {
            $this->actingAs($actor);
            $id = $upload($payload)->assertCreated()->json('data._id');
            $document = ArchiveDocument::findOrFail(new ObjectId($id));
            $this->assertSame((string) $folder->getKey(), (string) $document->categoryId);
            $this->assertContains($id, array_map('strval', $check->fresh()->linkedArchiveIds));
            $this->assertSame('open', $check->fresh()->correctiveStatus);
        }
        $this->actingAs($owner);
        $beforeLinks = array_map('strval', $check->fresh()->linkedArchiveIds);
        $beforeDocuments = ArchiveDocument::count();
        \App\Models\Notification::creating(fn () => throw new \RuntimeException('Simulated notification failure'));
        $this->withoutExceptionHandling();
        try {
            $upload($payload);
            $this->fail('Notification failure should roll back the upload.');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Simulated notification failure', $exception->getMessage());
        } finally {
            \App\Models\Notification::flushEventListeners();
            $this->withExceptionHandling();
        }
        $this->assertSame($beforeDocuments, ArchiveDocument::count());
        $this->assertSame($beforeLinks, array_map('strval', $check->fresh()->linkedArchiveIds));
        $upload(array_replace($payload, ['categoryId' => '', 'checkId' => '']))->assertCreated();
        $stranger = $this->user($unit, 'department_head');
        $this->actingAs($stranger); $upload($payload)->assertForbidden();
        $this->actingAs($owner);
        $check->forceFill(['departmentId' => $other->getKey()])->save();
        $upload($payload)->assertForbidden();
        $check->forceFill(['departmentId' => $unit->getKey(), 'correctiveStatus' => 'closed'])->save();
        $upload($payload)->assertForbidden();
        foreach ([2, 3] as $role) {
            $ordinary = $this->user($unit, 'faculty_staff', $role, ['assignedDepartmentIds' => [$unit->getKey()]]);
            $field = $role === 2 ? 'auditorId' : 'auditeeId';
            $check->forceFill([$field => $ordinary->getKey(), 'correctiveStatus' => 'open'])->save();
            $this->actingAs($ordinary);
            $permissions = app(\App\Services\QmsFolderAccess::class)->permissions($ordinary, $unit);
            $this->assertFalse($permissions['upload']);
            $this->assertTrue($permissions['correctiveUpload']);
            $rootPayload = array_replace($payload, ['categoryId' => '']);
            $id = $upload(array_replace($rootPayload, ['visibility' => 'department', 'accessUserIds' => [(string) $stranger->getKey()]]))->assertCreated()->json('data._id');
            $correctiveFile = ArchiveDocument::findOrFail(new ObjectId($id));
            $this->assertSame('owner', $correctiveFile->visibility);
            $this->assertSame([], $correctiveFile->accessUserIds);
            $observer = $this->user($unit);
            $this->actingAs($observer)->getJson('/api/v1/documents/'.$id)->assertNotFound();
            $this->actingAs($ordinary);
            $upload(array_replace($rootPayload, ['checkId' => '']))->assertForbidden();
            $upload($payload)->assertForbidden();
            $check->forceFill(['correctiveStatus' => 'closed'])->save();
            $upload($rootPayload)->assertForbidden();
            $this->assertFalse(app(\App\Services\QmsFolderAccess::class)->permissions($ordinary, $unit)['correctiveUpload']);
        }
    }
    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') { $this->markTestSkipped('Uses an isolated MongoDB database.'); }
        $this->databaseName = 'complitrack_qms_test_'.bin2hex(random_bytes(5));
        $this->directory = storage_path('framework/testing/'.$this->databaseName);
        File::ensureDirectoryExists($this->directory);
        config(['database.connections.mongodb.database' => $this->databaseName, 'filesystems.disks.local.root' => $this->directory,
            'qms.backup_directory' => $this->directory.'/backups', 'services.complitrack.encryption_key' => base64_encode(str_repeat('q', 32))]);
        DB::purge('mongodb');
        $this->assertSame($this->databaseName, DB::connection('mongodb')->getMongoDB()->getDatabaseName());
    }
    protected function tearDown(): void
    {
        if ($this->databaseName) {
            $database = DB::connection('mongodb')->getMongoDB();
            if ($database->getDatabaseName() === $this->databaseName && str_starts_with($this->databaseName, 'complitrack_qms_test_')) { $database->drop(); }
            DB::purge('mongodb');
        }
        if ($this->directory && is_dir($this->directory)) {
            $resolved = realpath($this->directory); $allowed = realpath(storage_path('framework/testing'));
            if ($resolved && $allowed && str_starts_with($resolved, $allowed.DIRECTORY_SEPARATOR)) { File::deleteDirectory($resolved); }
        }
        parent::tearDown();
    }
    public function test_browser_views_and_stars_only_narrow_current_document_permissions(): void
    {
        $this->migrate();
        $units = $this->units(); $unit = $units->first(); $outside = $units->last();
        $reader = $this->user($unit, 'faculty_staff'); $owner = $this->user($unit);
        $shared = $this->document($unit, $owner, ['title' => 'Alpha shared', 'visibility' => 'restricted', 'accessUserIds' => [$reader->getKey()]]);
        $own = $this->document($unit, $reader, ['title' => 'Zulu personal', 'visibility' => 'owner']);
        $foreign = $this->document($outside, $owner);
        $old = $this->document($unit, $owner, ['title' => 'Old authorized']);
        $old->forceFill(['createdAt' => now()->subDays(60), 'updatedAt' => now()->subDays(60)])->save();
        $count = ArchiveDocument::count();
        $this->actingAs($reader)->getJson('/api/v1/documents?view=shared')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0._id', (string) $shared->getKey())->assertHeader('Cache-Control', 'no-store, private');
        $this->getJson('/api/v1/documents?view=recent')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents?sort=name')->assertOk()->assertJsonPath('data.0.title', 'Alpha shared');
        $this->getJson('/api/v1/documents?view=starred')->assertJsonPath('meta.total', 0);
        $this->patchJson('/api/v1/documents/'.$shared->getKey().'/star', ['starred' => true])->assertOk();
        $this->patchJson('/api/v1/documents/'.$shared->getKey().'/star', ['starred' => true])->assertOk();
        $this->assertCount(1, $reader->fresh()->qmsStarredIds);
        $this->actingAs($reader->fresh())->getJson('/api/v1/documents?view=starred')->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.isStarred', true);
        $this->patchJson('/api/v1/documents/'.$foreign->getKey().'/star', ['starred' => true])->assertNotFound();
        $this->getJson('/api/v1/documents?view=starred&unitId='.$outside->getKey())->assertJsonPath('meta.total', 0);
        $shared->update(['accessUserIds' => []]);
        $this->getJson('/api/v1/documents?view=starred')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents/'.$shared->getKey())->assertNotFound();
        $this->patchJson('/api/v1/documents/'.$shared->getKey().'/star', ['starred' => false])->assertNotFound();
        $auditor = $this->user($unit, 'faculty_staff', 2, ['assignedDepartmentIds' => [$unit->getKey()]]);
        $audit = Audit::create(['departmentId' => $unit->getKey(), 'auditorId' => $auditor->getKey(), 'status' => 'draft']);
        $own->update(['sharedAuditIds' => [$audit->getKey()]]);
        $this->getJson('/api/v1/documents?view=audit')->assertOk()->assertJsonPath('meta.total', 1);
        $this->actingAs($auditor)->getJson('/api/v1/documents?view=audit')->assertOk()->assertJsonPath('meta.total', 1);
        $audit->update(['status' => 'revoked']);
        $this->actingAs($auditor->fresh())->getJson('/api/v1/documents?view=audit')->assertJsonPath('meta.total', 0);
        $this->assertSame($count, ArchiveDocument::count());
    }

    public function test_manual_repository_scopes_virtual_navigation_dual_responsibilities_and_revocation(): void
    {
        $this->migrate(); $units = $this->units(); $own = $units->first(); $other = $units->last();
        $leader = $this->leader($own);
        $chair = $this->user($own, 'department_head', 2, ['archiveUnitIds' => [$own->getKey()], 'assignedDepartmentIds' => [$other->getKey()]]);
        $audit = Audit::create(['departmentId' => $other->getKey(), 'auditorId' => $chair->getKey(), 'reviewerId' => $leader->getKey(), 'status' => 'draft', 'title' => 'Assigned review']);
        $this->actingAs($leader)->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('preferredView', 'cycles');
        $root = $this->actingAs($leader)->postJson('/api/v1/documents/folders', ['name' => 'My chosen audit cycle', 'folderPolicy' => 'administration'])->assertCreated()->json('data._id');
        $folder = $this->postJson('/api/v1/documents/folders', ['name' => 'Custom department label', 'folderPolicy' => 'department', 'unitId' => (string) $own->getKey(), 'parentId' => $root])->assertCreated()->json('data._id');
        $evidence = $this->postJson('/api/v1/documents/folders', ['name' => 'Evidence', 'folderPolicy' => 'evidence', 'auditAssignmentId' => (string) $audit->getKey(), 'parentId' => $root])->assertCreated()->json('data._id');
        $notes = $this->postJson('/api/v1/documents/folders', ['name' => 'Private notes', 'folderPolicy' => 'notes', 'auditAssignmentId' => (string) $audit->getKey(), 'parentId' => $root])->assertCreated()->json('data._id');
        $owner = $this->user($other);
        $private = $this->document($other, $owner, ['categoryId' => new ObjectId($evidence), 'visibility' => 'restricted']);
        $shared = $this->document($other, $owner, ['categoryId' => new ObjectId($evidence), 'visibility' => 'restricted', 'sharedAuditIds' => [$audit->getKey()]]);
        $this->actingAs($chair)->getJson('/api/v1/documents/'.$private->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/'.$shared->getKey())->assertOk()->assertJsonPath('data.canManage', false)->assertJsonPath('data.canEdit', false);
        $this->postJson('/api/v1/documents/folders', ['name' => 'Chair subfolder', 'folderPolicy' => 'department', 'unitId' => (string) $own->getKey(), 'parentId' => $folder])->assertCreated();
        $this->postJson('/api/v1/documents/folders', ['name' => 'Forbidden management', 'folderPolicy' => 'department', 'unitId' => (string) $other->getKey()])->assertForbidden();
        $this->postJson('/api/v1/documents/folders', ['name' => 'Wider policy', 'folderPolicy' => 'administration', 'parentId' => $folder])->assertUnprocessable();
        $reader = $this->user($own);
        $reader->forceFill(['qmsFolderGrants' => [['unitId' => (string) $own->getKey(), 'actions' => ['view', 'upload'], 'classifications' => ['department']]]])->save();
        $upload = ['purpose' => 'qms', 'unitId' => (string) $own->getKey(), 'categoryId' => $folder, 'title' => 'Authorized auditee upload',
            'recordType' => 'physical-original', 'physicalLocation' => 'Department register', 'visibility' => 'department'];
        $record = $this->actingAs($reader)->postJson('/api/v1/documents/upload', $upload)->assertCreated()->json('data._id');
        $this->getJson('/api/v1/documents/'.$record)->assertOk()->assertJsonPath('data.canManage', false);
        $this->postJson('/api/v1/documents/'.$record.'/versions', $upload)->assertForbidden();
        $this->postJson('/api/v1/documents/folders', ['name' => 'Unauthorized manager', 'folderPolicy' => 'department', 'unitId' => (string) $own->getKey()])->assertForbidden();
        $tree = $this->actingAs($reader)->getJson('/api/v1/documents/tree')->assertOk();
        $navigation = collect($tree->json('repositoryFolders'));
        $this->assertTrue($navigation->contains('_id', $folder)); $this->assertFalse($navigation->contains('_id', $root)); $this->assertFalse($navigation->contains('_id', $notes)); $this->assertFalse($navigation->contains('_id', $evidence));
        $this->assertTrue($navigation->firstWhere('_id', $folder)['virtualRoot']);
        $this->assertNull($navigation->firstWhere('_id', $folder)['parentId']);
        $this->getJson('/api/v1/documents?search='.$shared->title)->assertJsonPath('meta.total', 0);
        $audit->update(['auditorId' => $owner->getKey()]);
        $this->actingAs($chair)->getJson('/api/v1/documents/'.$shared->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/tree')->assertJsonMissing(['_id' => $notes])->assertJsonMissing(['_id' => $evidence]);
        $this->assertNotNull(QmsCategory::find($notes)); $this->assertNotNull(ArchiveDocument::find($shared->getKey()));
        $this->actingAs($leader)->deleteJson('/api/v1/documents/folders/'.$root)->assertConflict();
        $this->patchJson('/api/v1/documents/folders/'.$root, ['operation' => 'move', 'parentId' => $folder])->assertUnprocessable();
    }

    public function test_internal_notes_uploads_and_versions_do_not_expand_department_or_evidence_access(): void
    {
        $this->migrate(); (require database_path('migrations/2026_11_16_190000_index_manual_qms_repository_folders.php'))->up();
        $unit = $this->units()->first(); $leader = $this->leader($unit);
        $auditor = $this->user($unit, 'faculty_staff', 2, ['assignedDepartmentIds' => [$unit->getKey()]]);
        $audit = Audit::create(['departmentId' => $unit->getKey(), 'auditorId' => $auditor->getKey(), 'reviewerId' => $leader->getKey(), 'status' => 'draft']);
        $binding = ['name' => 'Working notes', 'folderPolicy' => 'notes', 'auditAssignmentId' => (string) $audit->getKey()];
        $folder = $this->actingAs($auditor)->postJson('/api/v1/documents/folders', $binding)->assertCreated()->json('data._id');
        $this->postJson('/api/v1/documents/folders', $binding)->assertUnprocessable();
        $record = ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(), 'categoryId' => $folder,
            'title' => 'Auditor working notes', 'recordType' => 'file', 'visibility' => 'restricted', 'copyAuthorized' => true,
            'file' => UploadedFile::fake()->createWithContent('notes.pdf', "%PDF-1.4\nPrivate notes")];
        $source = $this->postJson('/api/v1/documents/upload', $record)->assertCreated()->json('data._id');
        $this->getJson('/api/v1/documents/'.$source)->assertOk()->assertJsonPath('data.canEdit', true);
        $this->get('/api/v1/documents/'.$source.'/download')->assertOk()->assertContent("%PDF-1.4\nPrivate notes");
        $this->postJson('/api/v1/documents/upload', array_replace($record, ['visibility' => 'department']))->assertUnprocessable();
        $chair = $this->user($unit, 'department_head');
        $this->actingAs($chair)->getJson('/api/v1/documents/'.$source)->assertNotFound();
        $this->get('/api/v1/documents/'.$source.'/download')->assertNotFound();
        $this->getJson('/api/v1/documents/tree')->assertJsonMissing(['_id' => $folder]);
        $this->assertTrue(app(\App\Services\QmsArchiveAccess::class)->isAuditTeamLeader($leader), 'Existing CET reviewer is ATL');
        $this->assertTrue(app(\App\Services\QmsRepositoryPolicy::class)->permissions($leader, QmsCategory::findOrFail($folder))['view'], 'ATL oversight includes notes');
        $this->actingAs($leader)->getJson('/api/v1/documents/'.$source)->assertOk();
        $this->deleteJson('/api/v1/documents/folders/'.$folder)->assertConflict();
        // A revised source never gains the explicit evidence grant held by the historical version.
        $category = QmsCategory::where('unitType', 'academic_department')->whereNull('parentId')->firstOrFail();
        $file = $this->document($unit, $chair, ['categoryId' => $category->getKey(), 'visibility' => 'department', 'sharedAuditIds' => [$audit->getKey()]]);
        $new = $this->postJson('/api/v1/documents/'.$file->getKey().'/versions', array_replace($record, ['categoryId' => (string) $category->getKey(), 'visibility' => 'department']))->assertCreated()->json('data._id');
        $this->assertSame([(string) $audit->getKey()], array_map('strval', $file->fresh()->sharedAuditIds));
        $this->assertSame([], ArchiveDocument::findOrFail($new)->sharedAuditIds);
        $this->actingAs($auditor)->getJson('/api/v1/documents/'.$new)->assertNotFound();
        $this->getJson('/api/v1/documents/'.$file->getKey())->assertOk()->assertJsonCount(1, 'versions');
        $audit->update(['status' => 'cancelled']);
        $this->getJson('/api/v1/documents/'.$file->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/'.$source)->assertNotFound();
        $this->assertNotNull(QmsCategory::find($folder));
    }

    public function test_user_subfolders_are_department_scoped_inherit_restrictions_and_protect_roots(): void
    {
        $this->migrate();
        (require database_path('migrations/2026_11_14_150000_index_qms_user_subfolders.php'))->up();
        $units = $this->units(); $unit = $units->first(); $other = $units->last();
        $root = QmsCategory::where('unitType', 'academic_department')->whereNull('parentId')->firstOrFail();
        $chair = $this->user($unit, 'department_head'); $collaborator = $this->user($unit, 'department_head');
        $base = ['unitId' => (string) $unit->getKey(), 'parentId' => (string) $root->getKey(), 'name' => 'AY 2026-2027'];
        $folder = $this->actingAs($chair)->postJson('/api/v1/documents/folders', $base)->assertCreated()->json('data._id');
        $created = QmsCategory::findOrFail($folder);
        $this->assertSame((string) $unit->getKey(), (string) $created->departmentId);
        $this->assertSame((string) $unit->collegeId, (string) $created->collegeId);
        $this->assertSame('department', $created->classification); $this->assertTrue($created->userManaged);
        $this->postJson('/api/v1/documents/folders', array_replace($base, ['name' => ' ay 2026-2027 ']))->assertUnprocessable();
        foreach (['../bad', 'bad/name', '..', '   '] as $name) { $this->postJson('/api/v1/documents/folders', array_replace($base, ['name' => $name]))->assertUnprocessable(); }
        foreach (['collegeId', 'departmentId', 'classification', 'userManaged', 'auditId'] as $field) {
            $this->postJson('/api/v1/documents/folders', $base + [$field => (string) $other->getKey()])->assertUnprocessable();
        }
        $child = $this->actingAs($collaborator)->postJson('/api/v1/documents/folders', array_replace($base, ['parentId' => $folder, 'name' => 'Semester 1']))->assertCreated()->json('data._id');
        $this->patchJson('/api/v1/documents/folders/'.$folder, ['unitId' => (string) $unit->getKey(), 'operation' => 'rename', 'name' => 'Academic year'])->assertOk();
        $this->deleteJson('/api/v1/documents/folders/'.$folder, ['unitId' => (string) $unit->getKey()])->assertConflict();
        $this->patchJson('/api/v1/documents/folders/'.$folder, ['unitId' => (string) $unit->getKey(), 'operation' => 'move', 'parentId' => $child])->assertUnprocessable();
        $this->patchJson('/api/v1/documents/folders/'.$folder, ['unitId' => (string) $other->getKey(), 'operation' => 'move', 'parentId' => null])->assertNotFound();
        foreach (['rename', 'move'] as $operation) {
            $this->patchJson('/api/v1/documents/folders/'.$root->getKey(), ['unitId' => (string) $unit->getKey(), 'operation' => $operation, 'name' => 'Forbidden'])->assertForbidden();
        }
        $this->deleteJson('/api/v1/documents/folders/'.$root->getKey(), ['unitId' => (string) $unit->getKey()])->assertForbidden();
        $this->patchJson('/api/v1/documents/folders/'.$child, ['unitId' => (string) $unit->getKey(), 'operation' => 'move', 'parentId' => null])->assertOk();
        $record = ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(), 'categoryId' => $child, 'title' => 'Signed register',
            'recordType' => 'physical-original', 'physicalLocation' => 'Cabinet A', 'visibility' => 'department'];
        $document = $this->postJson('/api/v1/documents/upload', $record)->assertCreated()->json('data._id');
        $this->postJson('/api/v1/documents/upload', array_replace($record, ['visibility' => 'college']))->assertUnprocessable();
        $this->deleteJson('/api/v1/documents/folders/'.$child, ['unitId' => (string) $unit->getKey()])->assertConflict();
        $this->actingAs($this->user($other, 'department_head'))->getJson('/api/v1/documents/tree')->assertOk()->assertJsonMissing(['_id' => $child]);
        $this->getJson('/api/v1/documents/'.$document)->assertNotFound();
        $this->postJson('/api/v1/documents/upload', array_replace($record, ['unitId' => (string) $other->getKey()]))->assertForbidden();
        $this->actingAs($chair)->deleteJson('/api/v1/documents/folders/'.$folder, ['unitId' => (string) $unit->getKey()])->assertOk();
        $this->assertFalse(QmsCategory::findOrFail($folder)->isActive);
        $this->assertNotNull(ArchiveDocument::find($document));
        $this->assertGreaterThanOrEqual(5, \App\Models\AuditLog::where('entityType', 'qms_category')->count());
        $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(1, 'units');
        $college = College::findOrFail($unit->collegeId); $college->isActive = false; $college->save();
        $this->postJson('/api/v1/documents/folders', array_replace($base, ['name' => 'Inactive college']))->assertForbidden();
    }

    public function test_folder_responsibilities_grants_classification_and_revocation_are_enforced_by_api(): void
    {
        $this->migrate(); $units = $this->units(); $unit = $units->first(); $other = $units->last();
        $college = College::firstOrFail(); $base = ['unitId' => (string) $unit->getKey(), 'name' => 'Working folder'];
        $super = $this->user($unit, 'faculty_staff', 0);
        foreach ([$super, $this->user($unit), $this->user($unit, 'faculty_staff', 2, ['assignedDepartmentIds' => [$unit->getKey()]]), $this->user($unit, 'faculty_staff', 1)] as $actor) {
            $this->actingAs($actor)->postJson('/api/v1/documents/folders', $base)->assertForbidden();
        }
        $secretary = $this->user($unit, 'college_secretary', 3, ['archiveCollegeIds' => [$college->getKey()]]);
        foreach ([$unit, $other, Department::where('unitType', 'college_office')->firstOrFail()] as $target) {
            $this->actingAs($secretary)->postJson('/api/v1/documents/folders', array_replace($base, ['unitId' => (string) $target->getKey()]))->assertCreated();
        }
        $outsideCollege = College::create(['collegeCode' => 'OTHER', 'collegeName' => 'Other', 'campusName' => 'Cagayan de Oro', 'isActive' => true]);
        $outside = Department::create(['departmentName' => 'Other unit', 'collegeId' => $outsideCollege->getKey(), 'unitType' => 'academic_department', 'ownershipVerified' => true, 'isActive' => true]);
        $this->postJson('/api/v1/documents/folders', array_replace($base, ['unitId' => (string) $outside->getKey()]))->assertForbidden();
        $dean = $this->user($unit, 'college_dean', 3, ['archiveCollegeIds' => [$college->getKey()]]);
        $this->actingAs($dean)->postJson('/api/v1/documents/folders', $base)->assertForbidden();
        $grants = ['grants' => [['unitId' => (string) $unit->getKey(), 'actions' => ['view', 'create', 'upload'], 'classifications' => ['department', 'restricted']]]];
        $this->patchJson('/api/v1/documents/folder-grants/'.$dean->getKey(), $grants)->assertForbidden();
        $this->actingAs($super)->patchJson('/api/v1/documents/folder-grants/'.$dean->getKey(), $grants)->assertOk();
        $restricted = QmsCategory::create(['collegeId' => $unit->collegeId, 'unitType' => $unit->unitType, 'code' => 'RESTRICTED', 'name' => 'Restricted originals', 'classification' => 'restricted', 'isActive' => true]);
        $folder = $this->actingAs($dean->fresh())->postJson('/api/v1/documents/folders', array_replace($base, ['parentId' => (string) $restricted->getKey()]))->assertCreated()->json('data._id');
        $this->assertSame('restricted', QmsCategory::findOrFail($folder)->classification);
        $this->patchJson('/api/v1/documents/folders/'.$folder, $base + ['operation' => 'rename'])->assertForbidden();
        $record = ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(), 'categoryId' => $folder, 'title' => 'Controlled physical register', 'recordType' => 'physical-original', 'physicalLocation' => 'Dean safe', 'visibility' => 'restricted'];
        $document = $this->postJson('/api/v1/documents/upload', $record)->assertCreated()->json('data._id');
        $this->postJson('/api/v1/documents/upload', array_replace($record, ['visibility' => 'department']))->assertUnprocessable();
        $this->actingAs($super)->patchJson('/api/v1/documents/folder-grants/'.$dean->getKey(), ['grants' => []])->assertOk();
        $this->actingAs($dean->fresh())->getJson('/api/v1/documents/'.$document)->assertNotFound();
        $this->getJson('/api/v1/documents?search=Controlled')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents/tree')->assertJsonMissing(['_id' => $folder]);
        $atl = $this->leader($unit);
        $this->actingAs($atl)->postJson('/api/v1/documents/folders', array_replace($base, ['name' => 'Audit work']))->assertCreated();
        $this->postJson('/api/v1/documents/folders', array_replace($base, ['unitId' => (string) $other->getKey(), 'name' => 'CET repository work']))->assertCreated();
        $cluster = $this->user($unit, 'cluster_administrator', 3, ['archiveCluster' => 'cluster_a']);
        $this->actingAs($cluster)->postJson('/api/v1/documents/folders', array_replace($base, ['name' => 'Cluster work']))->assertCreated();
        $this->postJson('/api/v1/documents/folders', array_replace($base, ['unitId' => (string) $outside->getKey()]))->assertForbidden();
        $this->assertSame(5, Department::where('collegeName', 'CET')->where('unitType', 'academic_department')->count());
        $this->assertSame(1, Department::where('collegeName', 'CET')->where('unitType', 'college_office')->count());
    }

    public function test_unregistered_cluster_keys_do_not_grant_archive_scope(): void
    {
        $this->migrate();
        $unit = $this->units()->first();
        $legacy = Department::create(['departmentName' => 'Legacy home office', 'collegeName' => 'CET',
            'unitType' => 'legacy_unclassified', 'ownershipVerified' => false, 'isActive' => true]);
        $actor = $this->user($legacy);
        $authorized = $this->document($unit, $actor);
        $unverified = $this->document($legacy, $actor, ['ownershipVerified' => false]);
        $this->actingAs($actor)->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('ownershipReviewRequired', true)->assertJsonCount(0, 'units');
        $actor->update(['archiveResponsibility' => 'cluster_administrator', 'archiveCluster' => 'cluster_a']);
        $this->actingAs($actor->fresh())->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('ownershipReviewRequired', false)
            ->assertJsonCount(0, 'units')->assertJsonPath('total', 0);
        $this->getJson('/api/v1/documents/'.$authorized->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/'.$unverified->getKey())->assertNotFound();
        $actor->update(['archiveCluster' => null, 'archiveCollegeIds' => []]);
        $this->actingAs($actor->fresh())->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('ownershipReviewRequired', false)->assertJsonCount(0, 'units');
        $this->getJson('/api/v1/documents/'.$authorized->getKey())->assertNotFound();
        $this->assertSame((string) $legacy->getKey(), (string) $actor->fresh()->departmentId);
        $this->assertFalse($legacy->fresh()->ownershipVerified);
    }

    public function test_current_folder_department_shortcuts_metadata_and_latest_versions(): void
    {
        $this->migrate(); $own = $this->units()->first(); $other = $this->units()->last();
        $chair = $this->user($own, 'department_head', 2, ['archiveUnitIds' => [$own->getKey()], 'assignedDepartmentIds' => [$other->getKey()]]);
        $leader = $this->leader($own);
        $audit = Audit::create(['departmentId' => $other->getKey(), 'auditorId' => $chair->getKey(), 'status' => 'draft']);
        $parent = $this->actingAs($leader)->postJson('/api/v1/documents/folders', ['name' => 'Manual parent', 'folderPolicy' => 'department', 'unitId' => (string) $own->getKey()])->assertCreated()->json('data._id');
        $child = $this->postJson('/api/v1/documents/folders', ['name' => 'Nested child', 'folderPolicy' => 'department', 'unitId' => (string) $own->getKey(), 'parentId' => $parent])->assertCreated()->json('data._id');
        $doc = $this->document($own, $chair, ['categoryId' => new ObjectId($parent), 'versionNumber' => 1]);
        $doc->versionGroupId = $doc->getKey(); $doc->save();
        $latest = $this->document($own, $chair, ['categoryId' => new ObjectId($parent), 'versionGroupId' => $doc->getKey(), 'previousVersionId' => $doc->getKey(), 'versionNumber' => 2]);
        $nested = $this->document($own, $chair, ['categoryId' => new ObjectId($child)]);
        $separate = $this->document($own, $chair, ['title' => $latest->title, 'categoryId' => new ObjectId($parent)]);
        $foreign = $this->document($other, $leader);
        $shared = $this->document($other, $leader, ['visibility' => 'restricted', 'sharedAuditIds' => [$audit->getKey()]]);
        $this->actingAs($chair)->getJson('/api/v1/documents?view=my&scope=current&categoryId='.$parent)->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonMissing(['_id' => (string) $doc->getKey()])->assertJsonMissing(['_id' => (string) $nested->getKey()]);
        $this->getJson('/api/v1/documents?view=department')->assertOk()->assertJsonPath('meta.total', 3)->assertJsonMissing(['_id' => (string) $shared->getKey()]);
        $this->getJson('/api/v1/documents?view=my')->assertOk()->assertJsonPath('meta.total', 4)->assertJsonMissing(['_id' => (string) $foreign->getKey()]);
        // Recent lists files actually opened by this user, not newly created records.
        $this->getJson('/api/v1/documents?view=recent')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents?view=cycles')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0._id', (string) $shared->getKey());
        $this->getJson('/api/v1/documents?view=assigned')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents/'.$latest->getKey())->assertOk()->assertJsonCount(2, 'versions');
        $this->patchJson('/api/v1/documents/'.$doc->getKey().'/star', ['starred' => true])->assertOk();
        $this->actingAs($chair->fresh())->getJson('/api/v1/documents?view=starred')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0._id', (string) $latest->getKey())->assertJsonPath('data.0.isStarred', true);
        $this->patchJson('/api/v1/documents/'.$latest->getKey().'/star', ['starred' => false])->assertOk();
        $this->actingAs($chair->fresh())->getJson('/api/v1/documents?view=starred')->assertJsonPath('meta.total', 0);
        $tree = $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('departmentUnitIds.0', (string) $own->getKey())->assertJsonCount(1, 'assignedAudits');
        $metadata = collect($tree->json('repositoryFolders'))->firstWhere('_id', $parent);
        $this->assertSame($own->departmentName, $metadata['ownerName']); $this->assertNotEmpty($metadata['updatedAt']);
        $this->patchJson('/api/v1/documents/folders/'.$parent.'/star', ['starred' => true])->assertOk();
        $this->actingAs($chair->fresh())->getJson('/api/v1/documents/tree')->assertJsonFragment(['isStarred' => true]);
        $this->getJson('/api/v1/documents/folders/'.$parent)->assertOk()->assertJsonPath('data.ownerName', $own->departmentName);
        $foreignFolder = $this->actingAs($leader)->postJson('/api/v1/documents/folders', ['name' => 'Other department', 'folderPolicy' => 'department', 'unitId' => (string) $other->getKey()])->assertCreated()->json('data._id');
        $this->actingAs($chair)->getJson('/api/v1/documents/folders/'.$foreignFolder)->assertNotFound();
        $this->patchJson('/api/v1/documents/folders/'.$foreignFolder.'/star', ['starred' => true])->assertNotFound();
        $audit->update(['status' => 'revoked']);
        $this->actingAs($chair->fresh())->getJson('/api/v1/documents/tree')->assertJsonCount(0, 'assignedAudits');
        $this->getJson('/api/v1/documents/'.$shared->getKey())->assertNotFound();
        $leader->update(['departmentId' => null]);
        $this->actingAs($leader->fresh())->getJson('/api/v1/documents/tree')->assertJsonPath('departmentSelection', true)->assertJsonCount(6, 'departmentUnitIds');
    }

    public function test_hidden_system_categories_keep_documents_discoverable_without_crossing_workspace_or_permission_boundaries(): void
    {
        $this->migrate(); $unit = $this->units()->first(); $other = $this->units()->last();
        $owner = $this->user($unit, 'department_head'); $peer = $this->user($unit);
        $system = QmsCategory::create(['code' => 'LEGACY-SYSTEM-TEST', 'name' => 'Legacy system category', 'collegeId' => $unit->collegeId,
            'unitType' => $unit->unitType, 'parentId' => null, 'isActive' => true, 'userManaged' => false]);
        $child = QmsCategory::create(['code' => 'LEGACY-CHILD-TEST', 'name' => 'Legacy system child', 'collegeId' => $unit->collegeId,
            'unitType' => $unit->unitType, 'parentId' => $system->getKey(), 'isActive' => true, 'userManaged' => false]);
        $this->assertContains((string) $system->getKey(), app(\App\Services\QmsBrowser::class)->workspaceCategoryIds($unit, null));
        $this->assertContains((string) $child->getKey(), app(\App\Services\QmsBrowser::class)->workspaceCategoryIds($unit, null));
        $folder = QmsCategory::create(['code' => 'WORKSPACE-TEST', 'name' => 'Workspace child', 'collegeId' => $unit->collegeId,
            'unitType' => $unit->unitType, 'departmentId' => $unit->getKey(), 'parentId' => $child->getKey(), 'isActive' => true,
            'userManaged' => true, 'classification' => 'department', 'createdByUserId' => $owner->getKey()]);
        $hiddenChild = QmsCategory::create(['code' => 'HIDDEN-CHILD-TEST', 'name' => 'Hidden category in workspace', 'collegeId' => $unit->collegeId,
            'unitType' => $unit->unitType, 'departmentId' => $unit->getKey(), 'parentId' => $folder->getKey(), 'isActive' => true,
            'userManaged' => false, 'classification' => 'department']);
        $repository = QmsCategory::create(['code' => 'REPOSITORY-TEST', 'name' => 'Repository boundary', 'collegeId' => $unit->collegeId,
            'unitType' => $unit->unitType, 'departmentId' => $unit->getKey(), 'parentId' => $child->getKey(), 'isActive' => true,
            'folderPolicy' => 'department', 'classification' => 'department']);
        $root = $this->document($unit, $owner, ['title' => 'Direct root']);
        $legacy = $this->document($unit, $owner, ['title' => 'Legacy reference', 'recordType' => 'digital-reference',
            'documentReference' => 'LEGACY-REF-001', 'categoryId' => $child->getKey()]);
        $physical = $this->document($unit, $owner, ['title' => 'Physical original', 'recordType' => 'physical-original',
            'physicalLocation' => 'Unit cabinet A', 'categoryId' => (string) $system->getKey()]);
        $nested = $this->document($unit, $owner, ['title' => 'Nested workspace', 'categoryId' => $folder->getKey()]);
        $nestedHidden = $this->document($unit, $owner, ['title' => 'Nested hidden category', 'categoryId' => $hiddenChild->getKey()]);
        $repositoryFile = $this->document($unit, $owner, ['title' => 'Repository file', 'categoryId' => $repository->getKey()]);
        $foreign = $this->document($other, $owner, ['title' => 'Foreign department', 'categoryId' => $child->getKey()]);
        $restricted = $this->document($unit, $peer, ['title' => 'Restricted peer', 'categoryId' => $child->getKey(), 'visibility' => 'restricted']);
        $count = ArchiveDocument::count();
        $this->actingAs($owner);
        foreach (['my', 'department'] as $view) {
            $query = '/api/v1/documents?'.http_build_query(['view' => $view, 'scope' => 'current', 'unitId' => (string) $unit->getKey()]);
            $this->getJson($query)->assertOk()->assertJsonPath('meta.total', 3)
                ->assertJsonFragment(['_id' => (string) $root->getKey()])->assertJsonFragment(['_id' => (string) $legacy->getKey()])
                ->assertJsonFragment(['_id' => (string) $physical->getKey()])->assertJsonMissing(['_id' => (string) $nested->getKey()])
                ->assertJsonMissing(['_id' => (string) $nestedHidden->getKey()])->assertJsonMissing(['_id' => (string) $repositoryFile->getKey()])
                ->assertJsonMissing(['_id' => (string) $foreign->getKey()])->assertJsonMissing(['_id' => (string) $restricted->getKey()]);
            $this->getJson($query.'&search=LEGACY-REF-001')->assertOk()->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0._id', (string) $legacy->getKey());
            $this->getJson($query.'&categoryId='.$folder->getKey())->assertOk()->assertJsonPath('meta.total', 2)
                ->assertJsonFragment(['_id' => (string) $nested->getKey()])->assertJsonFragment(['_id' => (string) $nestedHidden->getKey()]);
        }
        $this->assertSame($count, ArchiveDocument::count());
        $this->assertSame((string) $child->getKey(), (string) $legacy->fresh()->categoryId);
    }

    public function test_document_actions_enforce_scope_and_preserve_protected_evidence_and_deleted_bytes(): void
    {
        $this->migrate(); $own = $this->units()->first(); $other = $this->units()->last();
        $chair = $this->user($own, 'department_head'); $reader = $this->user($own); $leader = $this->leader($own);
        $folder = $this->actingAs($chair)->postJson('/api/v1/documents/folders', ['name' => 'Destination', 'unitId' => (string) $own->getKey()])->assertCreated()->json('data._id');
        $doc = $this->document($own, $chair); $foreign = $this->document($other, $chair);
        $this->patchJson('/api/v1/documents/'.$doc->getKey(), ['operation' => 'rename', 'name' => 'Renamed record'])->assertOk()->assertJsonPath('data.title', 'Renamed record');
        $this->patchJson('/api/v1/documents/'.$doc->getKey(), ['operation' => 'move', 'folderId' => $folder])->assertOk()->assertJsonPath('data.categoryId', $folder);
        $this->patchJson('/api/v1/documents/'.$foreign->getKey(), ['operation' => 'rename', 'name' => 'Forbidden'])->assertNotFound();
        $this->actingAs($reader)->patchJson('/api/v1/documents/'.$doc->getKey(), ['operation' => 'rename', 'name' => 'Forbidden'])->assertForbidden();
        $this->deleteJson('/api/v1/documents/'.$doc->getKey())->assertForbidden();
        $audit = Audit::create(['departmentId' => $own->getKey(), 'auditorId' => $reader->getKey(), 'status' => 'draft', 'items' => [['evidence' => [['archiveId' => (string) $doc->getKey()]]]]]);
        $this->actingAs($chair)->deleteJson('/api/v1/documents/'.$doc->getKey())->assertForbidden();
        $this->patchJson('/api/v1/documents/'.$doc->getKey(), ['operation' => 'move', 'folderId' => $folder])->assertForbidden();
        $group = new ObjectId();
        $removable = $this->document($own, $chair, ['categoryId' => new ObjectId($folder), 'versionGroupId' => $group, 'versionNumber' => 1]);
        $revision = $this->document($own, $chair, ['categoryId' => new ObjectId($folder), 'versionGroupId' => $group, 'versionNumber' => 2]);
        $removable->forceFill(['onlyofficeWorkspace' => ['closed' => false, 'expires' => time() + 600]])->save();
        $this->patchJson('/api/v1/documents/'.$revision->getKey(), ['operation' => 'rename', 'name' => 'Blocked during editing'])->assertForbidden();
        $removable->forceFill(['onlyofficeWorkspace' => ['closed' => true, 'expires' => time() + 600]])->save();
        $this->deleteJson('/api/v1/documents/'.$revision->getKey())->assertOk();
        $this->assertGreaterThan(0, $removable->fresh()->qmsMutationRevision);
        $this->assertNotNull($removable->fresh()->deletedAt); $this->assertNotNull($revision->fresh()->deletedAt);
        $this->getJson('/api/v1/documents/'.$revision->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/'.$removable->getKey().'/download')->assertNotFound();
        $this->postJson('/api/v1/documents/'.$revision->getKey().'/editor', ['mode' => 'edit'])->assertNotFound();
        $this->assertNotNull(ArchiveDocument::find($removable->getKey()));
        $this->getJson('/api/v1/documents?categoryId='.$folder)->assertOk()->assertJsonPath('meta.total', 1);
    }

    public function test_repeatable_qms_performance_sample(): void
    {
        if (!getenv('QMS_BENCHMARK')) { $this->markTestSkipped('Opt-in repeatable performance sample.'); }
        $this->migrate(); $unit = $this->units()->first(); $actor = $this->user($unit, 'department_head');
        $audit = Audit::create(['departmentId' => $unit->getKey(), 'auditorId' => $actor->getKey(), 'status' => 'draft']);
        $folder = null;
        for ($i = 0; $i < 30; $i++) {
            $folder = QmsCategory::create(['collegeId' => $unit->collegeId, 'departmentId' => $unit->getKey(), 'unitType' => $unit->unitType,
                'code' => 'PERF-'.$i, 'name' => 'Performance folder '.$i, 'isActive' => true, 'userManaged' => true, 'folderPolicy' => 'department']);
        }
        for ($i = 0; $i < 120; $i++) {
            $this->document($unit, $actor, ['title' => 'Performance document '.$i, 'categoryId' => $folder->getKey(), 'sharedAuditIds' => [$audit->getKey()]]);
        }
        $this->actingAs($actor);
        $paths = ['tree' => '/tree', 'my' => '?view=my&scope=current', 'department' => '?view=department&scope=current',
            'assigned' => '?view=assigned&scope=current', 'shared' => '?view=shared', 'recent' => '?view=recent',
            'audit' => '?view=audit', 'starred' => '?view=starred', 'folder' => '?categoryId='.$folder->getKey().'&perPage=12',
            'search' => '?search=Performance&perPage=12'];
        $result = [];
        foreach ($paths as $name => $path) {
            $times = $queries = $bytes = $databaseTimes = [];
            for ($run = 0; $run < 21; $run++) {
                $probe = new \Tests\Support\QmsQueryProbe();
                \MongoDB\Driver\Monitoring\addSubscriber($probe);
                $start = hrtime(true);
                try { $response = $this->getJson('/api/v1/documents'.$path)->assertOk(); }
                finally { \MongoDB\Driver\Monitoring\removeSubscriber($probe); }
                if ($run === 0) { continue; }
                $times[] = (hrtime(true) - $start) / 1e6; $queries[] = $probe->count;
                $databaseTimes[] = $probe->milliseconds; $bytes[] = strlen($response->getContent());
            }
            sort($times); sort($databaseTimes);
            $result[$name] = ['median_ms' => round(($times[9] + $times[10]) / 2, 2), 'p95_ms' => round($times[18], 2),
                'mongo_commands' => max($queries), 'mongo_median_ms' => round(($databaseTimes[9] + $databaseTimes[10]) / 2, 2), 'bytes' => max($bytes)];
        }
        File::put(storage_path('framework/testing/qms-performance-'.basename(getenv('QMS_BENCHMARK')).'.json'), json_encode($result, JSON_PRETTY_PRINT));
        $db = DB::connection('mongodb')->getMongoDB();
        $query = app(\App\Services\QmsArchiveAccess::class)->documents($actor)
            ->whereIn('categoryId', [new ObjectId((string) $folder->getKey()), (string) $folder->getKey()]);
        $filter = $query->toBase()->toMql()['find'][0];
        $explain = $db->command(['explain' => ['find' => 'archive_documents', 'filter' => (object) $filter], 'verbosity' => 'executionStats'])->toArray()[0];
        $this->assertSame(120, $explain->executionStats->nReturned);
        File::put(storage_path('framework/testing/qms-query-plan.json'), json_encode($explain, JSON_PRETTY_PRINT));
    }

    public function test_batch_action_hints_match_authoritative_checks_and_do_not_grant_access(): void
    {
        $this->migrate(); $unit = $this->units()->first(); $owner = $this->user($unit, 'department_head');
        $plain = $this->document($unit, $owner);
        $anchor = $this->document($unit, $owner, ['versionNumber' => 1]);
        $new = $this->document($unit, $owner, ['versionGroupId' => $anchor->getKey(), 'versionNumber' => 2]);
        $auditLinked = $this->document($unit, $owner);
        $checkLinked = $this->document($unit, $owner);
        $editor = $this->document($unit, $owner);
        $editor->forceFill(['onlyofficeWorkspace' => ['closed' => false, 'expires' => time() + 3600]])->save();
        Audit::create(['departmentId' => $unit->getKey(), 'items' => [['evidence' => [['archiveId' => (string) $auditLinked->getKey()]]]]]);
        ComplianceCheck::create(['departmentId' => $unit->getKey(), 'linkedArchiveIds' => [(string) $checkLinked->getKey()]]);
        $documents = collect([$plain, $anchor, $new, $auditLinked, $checkLinked, $editor]);
        $actions = app(\App\Services\QmsDocumentActions::class);
        $this->actingAs($owner)->getJson('/api/v1/documents')->assertOk();
        $probe = new \Tests\Support\QmsQueryProbe(); \MongoDB\Driver\Monitoring\addSubscriber($probe);
        try { $batch = $actions->presentationCapabilities($documents); }
        finally { \MongoDB\Driver\Monitoring\removeSubscriber($probe); }
        $this->assertSame(3, $probe->count, 'A page needs three reads regardless of row count.');
        foreach ($documents as $document) {
            $this->assertSame($actions->capabilities($owner, $document, true), $batch[(string) $document->getKey()]);
        }
        $this->assertTrue($batch[(string) $plain->getKey()]['canDelete']);
        $this->assertFalse($batch[(string) $editor->getKey()]['canDelete']);
        $outsider = $this->user($this->units()->last(), 'department_head');
        $this->actingAs($outsider)->getJson('/api/v1/documents?categoryId='.new ObjectId())->assertJsonCount(0, 'data');
        $this->patchJson('/api/v1/documents/'.$plain->getKey(), ['operation' => 'rename', 'name' => 'Unauthorized'])->assertNotFound();
    }

    public function test_tree_reference_queries_are_bounded_and_folder_counts_preserve_direct_children(): void
    {
        $this->migrate(); $unit = $this->units()->first(); $actor = $this->user($unit, 'department_head');
        $parent = null; $folders = [];
        for ($depth = 0; $depth < 30; $depth++) {
            $parent = QmsCategory::create(['collegeId' => $unit->collegeId, 'departmentId' => $unit->getKey(), 'unitType' => $unit->unitType,
                'code' => 'DEEP-'.$depth, 'name' => 'Level '.$depth, 'parentId' => $parent?->getKey(),
                'isActive' => true, 'userManaged' => true, 'folderPolicy' => 'department']);
            $folders[] = $parent;
            $this->document($unit, $actor, ['categoryId' => $parent->getKey(), 'fileSize' => 1024]);
        }
        $this->actingAs($actor);
        $probe = new \Tests\Support\QmsQueryProbe(); \MongoDB\Driver\Monitoring\addSubscriber($probe);
        try { $response = $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('total', 30)->assertJsonPath('archiveStorageBytes', 30720); }
        finally { \MongoDB\Driver\Monitoring\removeSubscriber($probe); }
        $this->assertLessThanOrEqual(25, $probe->count, 'Repeated folder/unit pairs must reuse references: '.json_encode($probe->counts));
        $root = collect($response->json('categories'))->firstWhere('_id', (string) $folders[0]->getKey());
        $this->assertSame(2, $root['counts'][(string) $unit->getKey()], 'Counts include only the folder and immediate child.');
        $this->getJson('/api/v1/documents?categoryId='.$folders[0]->getKey())->assertJsonPath('meta.total', 1);
        $unit->update(['isActive' => false]);
        $this->getJson('/api/v1/documents')->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents/tree')->assertJsonCount(0, 'units');
    }

    private function migrate(): void { app(QmsArchiveMigration::class)->run(true); }
    private function user(Department $unit, string $responsibility = 'faculty_staff', int $role = 3, array $extra = []): User
    {
        return User::create($extra + ['fullName' => 'Test '.$responsibility, 'email' => bin2hex(random_bytes(5)).'@example.test',
            'isActive' => true, 'roleId' => $role, 'departmentId' => $unit->getKey(), 'archiveResponsibility' => $responsibility]);
    }
    private function leader(Department $unit): User
    {
        $leader = $this->user($unit, 'faculty_staff', 1);
        Audit::create(['departmentId' => $unit->getKey(), 'reviewerId' => $leader->getKey(), 'status' => 'draft']);
        return $leader;
    }

    private function document(Department $unit, User $owner, array $extra = []): ArchiveDocument
    {
        return ArchiveDocument::create($extra + ['fileCode' => 'QMS-'.bin2hex(random_bytes(4)), 'title' => $unit->departmentName.' record',
            'originalName' => 'record.pdf', 'recordType' => 'file', 'departmentId' => $unit->getKey(), 'collegeId' => $unit->collegeId,
            'uploadedByUserId' => $owner->getKey(), 'ownershipVerified' => true, 'visibility' => 'department']);
    }
    private function units() { return Department::where('unitType', 'academic_department')->orderBy('departmentCode')->get(); }

    public function test_editor_saves_encrypted_revisions_preserves_originals_and_rejects_unsigned_callbacks(): void
    {
        $this->migrate();
        config(['documents.url' => 'http://localhost:8082', 'documents.internal_url' => 'http://127.0.0.1:8082',
            'documents.app_url' => 'http://host.docker.internal:8000', 'documents.secret' => str_repeat('t', 48)]);
        $unit = $this->units()->first(); $leader = $this->leader($unit);
        $category = QmsCategory::where('unitType', 'academic_department')->firstOrFail();
        $original = "%PDF-1.4\nOriginal revision";
        $data = ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(), 'categoryId' => (string) $category->getKey(),
            'title' => 'Editable record', 'recordType' => 'file', 'visibility' => 'department', 'copyAuthorized' => true,
            'file' => UploadedFile::fake()->createWithContent('record.pdf', $original)];
        $first = $this->actingAs($leader)->post('/api/v1/documents/upload', $data, ['Accept' => 'application/json'])
            ->assertCreated()->json('data._id');
        $editor = $this->postJson('/api/v1/documents/'.$first.'/editor')->assertOk()->json();
        $session = $editor['sessionId']; $callback = '/api/document-editor/'.$session.'/callback';
        $fileToken = app(\App\Services\DocumentEditorToken::class)->sign(['payload' => ['url' => $editor['config']['document']['url']]]);
        $this->get('/api/document-editor/'.$session.'/file', ['Authorization' => 'Bearer '.$fileToken])->assertOk()->assertContent($original);
        $this->postJson($callback, ['status' => 6, 'key' => $editor['config']['document']['key']])->assertForbidden();
        $revised = "%PDF-1.4\nRevised text";
        \Illuminate\Support\Facades\Http::fake(['http://127.0.0.1:8082/cache/files/revision.pdf' => \Illuminate\Support\Facades\Http::response($revised)]);
        $payload = ['status' => 6, 'key' => $editor['config']['document']['key'], 'filetype' => 'pdf', 'url' => 'http://localhost:8082/cache/files/revision.pdf'];
        $token = app(\App\Services\DocumentEditorToken::class)->sign($payload);
        $this->postJson($callback, $payload + ['token' => $token])->assertOk()->assertJsonPath('error', 0);
        $saved = $this->getJson('/api/v1/document-editor/'.$session.'/status')->assertOk()->assertJsonCount(1, 'savedVersions')->json('currentId');
        $this->assertNotSame($first, $saved);
        $this->get('/api/v1/documents/'.$first.'/download')->assertOk()->assertContent($original);
        $this->get('/api/v1/documents/'.$saved.'/download')->assertOk()->assertContent($revised);
        $this->getJson('/api/v1/documents/'.$saved)->assertOk()->assertJsonCount(2, 'versions')->assertJsonPath('data.versionNumber', 2);
        $this->postJson($callback, $payload + ['token' => $token])->assertOk()->assertJsonPath('error', 0);
        $this->getJson('/api/v1/document-editor/'.$session.'/status')->assertOk()->assertJsonCount(1, 'savedVersions');
        $denied = $payload; $denied['url'] = 'http://attacker.test/file.pdf';
        $this->postJson($callback, $denied + ['token' => app(\App\Services\DocumentEditorToken::class)->sign($denied)])->assertUnprocessable();
        $this->actingAs($this->user($unit))->postJson('/api/v1/documents/'.$saved.'/editor')->assertForbidden();
        $leader->update(['isActive' => false]);
        $this->get('/api/document-editor/'.$session.'/file')->assertForbidden();
        \Illuminate\Support\Facades\Cache::store('file')->forget('document-editor:'.$session);
    }

    public function test_scoped_folder_uploads_preserve_atl_document_management_and_deny_super_admin_repository_access(): void
    {
        $this->migrate();
        $units = $this->units(); $unit = $units->first(); $other = $units->last();
        $owner = $this->user($unit, 'department_head');
        $document = $this->document($other, $owner, ['visibility' => 'restricted', 'downloadAllowed' => false, 'fileSize' => 2048]);
        $this->document($other, $owner, ['recordType' => 'digital-reference', 'fileSize' => 99999]);
        $super = $this->user($unit, 'faculty_staff', 0);
        $category = QmsCategory::where('unitType', 'academic_department')->firstOrFail();
        $record = ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(), 'categoryId' => (string) $category->getKey(),
            'title' => 'Leader reference', 'recordType' => 'digital-reference', 'documentReference' => 'QMS-LEADER', 'visibility' => 'department'];
        $this->actingAs($super)->getJson('/api/v1/documents/tree')->assertForbidden();
        $this->getJson('/api/v1/system/dashboard')->assertOk()->assertJsonMissingPath('data.stats.archivedDocuments')->assertJsonMissingPath('data.stats.archiveStorageBytes');
        $this->getJson('/api/v1/documents')->assertForbidden();
        foreach (['', '/download', '/verify-checksum'] as $suffix) {
            $this->getJson('/api/v1/documents/'.$document->getKey().$suffix)->assertForbidden();
        }
        $this->getJson('/api/v1/documents/organization')->assertForbidden();
        $this->getJson('/api/v1/directory/organization')->assertOk()->assertJsonMissingPath('users.0.email');
        $this->postJson('/api/v1/documents/upload', $record)->assertForbidden();
        $this->patchJson('/api/v1/documents/categories/'.$category->getKey(), ['name' => 'Denied rename'])->assertForbidden();
        $this->actingAs($owner)->postJson('/api/v1/documents/upload', $record)->assertCreated();
        foreach ([$this->user($unit), $this->user($unit, 'faculty_staff', 1), $this->user($unit, 'faculty_staff', 2)] as $actor) {
            $this->actingAs($actor)->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('canManageOrganization', false);
            $this->getJson('/api/v1/documents/organization')->assertForbidden();
            $this->postJson('/api/v1/documents/upload', $record)->assertForbidden();
        }
        $leader = $this->leader($unit);
        $this->actingAs($leader)->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(6, 'units')
            ->assertJsonPath('canManageOrganization', true)->assertJsonPath('canViewDocuments', true)->assertJsonPath('units.0.canCreate', true);
        $this->getJson('/api/v1/documents/'.$document->getKey())->assertOk()->assertJsonPath('data.canManage', true)->assertJsonPath('data.canDownload', true);
        $this->getJson('/api/v1/documents/organization')->assertOk();
        $this->postJson('/api/v1/documents/upload', $record)->assertCreated();
        $this->patchJson('/api/v1/documents/categories/'.$category->getKey(), ['name' => 'Leader category'])->assertForbidden();
        $this->patchJson('/api/v1/documents/'.$document->getKey().'/permissions', ['visibility' => 'restricted', 'downloadAllowed' => false, 'accessUserIds' => []])->assertOk();
        $leader->update(['isActive' => false]);
        $this->actingAs($leader)->getJson('/api/v1/documents/organization')->assertUnauthorized();
    }

    public function test_development_scenarios_reuse_existing_atl_and_users_and_preserve_authorization(): void
    {
        $this->migrate();
        \App\Models\Role::create(['roleId' => 2, 'permissions' => ['cars.verify', 'cars.close']]);
        config(['qms.import_directory' => $this->directory.'/imports', 'qms.development_directory' => $this->directory.'/development']);
        $it = Department::where('departmentCode', 'CET-IT')->firstOrFail();
        $super = $this->user($it, 'faculty_staff', 0);
        $legacyUnit = Department::create(['departmentName' => '[DEMO] Legacy admin office', 'collegeName' => 'CET', 'unitType' => 'legacy_unclassified', 'ownershipVerified' => false, 'isActive' => true]);
        $atl = $this->user($legacyUnit, 'faculty_staff', 1, ['email' => 'existing.atl@example.test']);
        $auditor = $this->user($it, 'faculty_staff', 2, ['assignedDepartmentIds' => [new ObjectId((string) $it->getKey())]]);
        $db = DB::connection('mongodb')->getMongoDB();
        $snapshotUser = fn ($user) => \MongoDB\BSON\Document::fromPHP($db->users->findOne(['_id' => new ObjectId((string) $user->getKey())]))->toCanonicalExtendedJSON();
        $before = $snapshotUser($atl); $beforeAuditor = $snapshotUser($auditor);
        $seeder = app(\App\Services\QmsDevelopmentData::class);
        $this->assertFalse($seeder->run()['applied']);
        $report = $seeder->run(true);
        $this->assertSame((string) $atl->getKey(), $report['atl']['id']);
        $this->assertSame(17, $report['createdAccounts']); $this->assertSame(2, $report['reusedAccounts']);
        $this->assertSame(1, User::where('roleId', 1)->count());
        $this->assertSame($before, $snapshotUser($atl)); $this->assertSame($beforeAuditor, $snapshotUser($auditor));
        $this->assertCount(11, $report['audits']); $this->assertCount(55, $report['documents']);
        $this->assertSame(7, ComplianceCheck::count());
        $counts = $seeder->counts();
        $this->assertTrue($seeder->run(true)['alreadySeeded']); $this->assertSame($counts, $seeder->counts());
        $users = collect($report['accounts'])->keyBy('key');
        $faculty = User::findOrFail($users['CET-IT:faculty_staff']['id']);
        $other = User::findOrFail($users['CET-ENV:department_head']['id']);
        $head = User::findOrFail($users['CET-IT:department_head']['id']);
        $dean = User::findOrFail($users['college_dean']['id']);
        $cluster = User::findOrFail($users['cluster_administrator']['id']);
        $this->assertSame(3, $cluster->roleId); $this->assertNotSame((string) $atl->getKey(), (string) $cluster->getKey());
        $public = ArchiveDocument::where('mockSeedKey', \App\Services\QmsDevelopmentData::KEY.':document:CET-IT:public')->firstOrFail();
        $this->actingAs($faculty)->getJson('/api/v1/documents/'.$public->getKey())->assertOk();
        $this->actingAs($other)->getJson('/api/v1/documents/'.$public->getKey())->assertNotFound();
        $this->getJson('/api/v1/documents/'.$public->getKey().'/download')->assertNotFound();
        $this->getJson('/api/v1/documents?search=IT%20syllabus')->assertJsonPath('meta.total', 0);
        $this->actingAs($dean)->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(6, 'units');
        $restricted = ArchiveDocument::where('mockSeedKey', \App\Services\QmsDevelopmentData::KEY.':document:CET-IT:restricted')->firstOrFail();
        $this->actingAs($other)->getJson('/api/v1/documents/'.$restricted->getKey())->assertNotFound();
        $this->actingAs($head)->getJson('/api/v1/documents/'.$restricted->getKey())->assertOk();
        $this->get('/auditee/dashboard')->assertOk()->assertSee('Authorized Oversight')->assertDontSee('QMS-DEMO-RETURNED');
        $submitted = Audit::where('mockSeedKey', \App\Services\QmsDevelopmentData::KEY.':audit:submitted')->firstOrFail();
        $this->actingAs($atl)->get('/audits/'.$submitted->getKey())->assertOk();
        $kitPlan = ArchiveDocument::where('sourceImportKey', 'complitrack-claveria-cet-demo-v1:DOC-PLAN-001')->firstOrFail();
        $this->get('/api/v1/documents/'.$kitPlan->getKey().'/download')->assertOk();
        $this->getJson('/api/v1/documents/'.$public->getKey())->assertOk()->assertJsonPath('data.canManage', true);
        $this->post('/audits/'.$submitted->getKey(), ['action' => 'accept', 'version' => $submitted->version, 'reviewNotes' => 'Authorized existing ATL reviewed the mock result.'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('accepted', $submitted->fresh()->status);
        $planId = $this->authorizedPlan($atl, $auditor, Department::findOrFail($auditor->assignedDepartmentIds[0]), 'Synthetic process', 'Synthetic requirement');
        $this->post('/audits', ['planId' => $planId, 'independenceConfirmed' => '1', 'independenceNotes' => 'No own work or declared conflict', 'title' => '[MOCK] ATL assignment acceptance test', 'scope' => 'Synthetic process', 'criteria' => 'Synthetic requirement', 'schedule' => now()->toDateString(),
            'departmentId' => (string) $it->getKey(), 'auditorId' => (string) $auditor->getKey()])->assertRedirect()->assertSessionHasNoErrors();
        $this->actingAs($cluster)->get('/audits/'.$submitted->getKey())->assertForbidden();
        $car = ComplianceCheck::where('checkCode', 'CAR-DEMO-002')->firstOrFail();
        $this->actingAs(User::findOrFail($car->auditeeId))->patchJson('/api/v1/compliance-checks/'.$car->getKey().'/status', ['correctiveStatus' => 'closed', 'remarks' => 'Unauthorized close'])->assertForbidden();
        $this->actingAs($atl)->patchJson('/api/v1/compliance-checks/'.$car->getKey().'/status', ['correctiveStatus' => 'closed', 'remarks' => 'ATL remains audit reviewer only'])->assertForbidden();
        $this->actingAs($auditor)->patchJson('/api/v1/compliance-checks/'.$car->getKey().'/status', ['correctiveStatus' => 'closed', 'remarks' => 'Assigned auditor verified the synthetic evidence.'])->assertForbidden();
        $credentials = json_decode(file_get_contents($report['credentialsFile']), true);
        foreach ($report['accounts'] as $account) {
            if ($account['status'] !== 'created') { continue; }
            $user = User::findOrFail($account['id']);
            $this->assertTrue(\Illuminate\Support\Facades\Hash::check($credentials[$user->email]['password'], $user->password));
        }
        $this->assertCount(17, array_unique(array_column($credentials, 'password')));
        $this->postJson('/api/v1/auth/login', ['email' => $faculty->email, 'password' => $credentials[$faculty->email]['password']])->assertOk()->assertJsonPath('user.roleId', 3);
        $digital = Audit::where('mockSeedKey', \App\Services\QmsDevelopmentData::KEY.':audit:digital-submission')->firstOrFail();
        $entry = $digital->evidenceRequests[0];
        $this->actingAs(User::findOrFail($entry['auditeeId']))->get('/auditee/evidence-requests?auditId='.$digital->getKey().'&requestId='.$entry['id'], ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->assertSee('/api/v1/documents/'.$entry['responses'][0]['archiveId'].'/download');
    }

    public function test_mock_document_import_verifies_files_preserves_permissions_and_skips_duplicates(): void
    {
        $this->migrate();
        config(['qms.import_directory' => $this->directory.'/imports']);
        $unit = Department::where('departmentCode', 'CET-IT')->firstOrFail();
        $super = $this->user($unit, 'faculty_staff', 0);
        $faculty = $this->user($unit);
        $auditor = $this->user($unit, 'faculty_staff', 2, ['assignedDepartmentIds' => [$unit->getKey()]]);
        $importer = app(\App\Services\MockArchiveImporter::class);
        $importLeader = $this->leader($unit);
        $directory = base_path('dataset_files/CompliTrack_CET_Demo_Kit-3');
        $plan = $importer->run($directory, $importLeader);
        $this->assertSame(27, $plan['toImport']); $this->assertSame(0, ArchiveDocument::count());
        $report = $importer->run($directory, $importLeader, true);
        $this->assertTrue($report['applied']); $this->assertCount(27, $report['records']);
        $this->assertFileExists($report['backup']); $this->assertSame(27, ArchiveDocument::count());
        $this->assertSame(27, $importer->run($directory, $importLeader, true)['existing']);
        $this->assertSame(27, ArchiveDocument::count());
        $first = ArchiveDocument::where('sourceImportKey', $plan['dataset'].':DOC-DPM-001')->firstOrFail();
        $this->actingAs($super)->get('/api/v1/documents/'.$first->getKey().'/download')->assertNotFound();
        $this->actingAs($this->leader($unit))->get('/api/v1/documents/'.$first->getKey().'/download')->assertOk()
            ->assertContent(file_get_contents($directory.'/documents/Academics/DPM-USTP-CET-001_Management_of_Learning.docx'));
        $this->actingAs($faculty)->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 27 - $report['restricted']);
        $restricted = ArchiveDocument::where('sourceImportKey', $plan['dataset'].':DOC-CHK-001')->firstOrFail();
        $this->getJson('/api/v1/documents/'.$restricted->getKey())->assertNotFound();
        $this->actingAs($auditor)->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 0);
        $first->forceFill(['checksum' => str_repeat('0', 64)])->save();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Existing import differs');
        $importer->run($directory, $importLeader, true);
    }

    public function test_backup_first_migration_preserves_ids_and_relationships_and_is_idempotent(): void
    {
        $official = Department::create(['departmentCode' => 'CET-IT', 'departmentName' => 'Information Technology', 'collegeName' => 'Collage of Engineering and Technology', 'isActive' => true]);
        $legacy = Department::create(['departmentCode' => 'DEMO-ENG', 'departmentName' => '[DEMO] Engineering', 'collegeName' => 'CET', 'isActive' => true]);
        $user = $this->user($legacy); $old = $this->document($legacy, $user); $known = $this->document($official, $user);
        $migration = app(QmsArchiveMigration::class);
        $plan = $migration->run(); $this->assertFalse($plan['applied']); $this->assertSame(2, Department::count());
        $applied = $migration->run(true); $this->assertTrue($applied['applied']);
        $backup = json_decode(file_get_contents($applied['backup']), true);
        $plaintext = app(ArchiveEncryptionService::class)->decrypt(base64_decode($backup['ciphertext']), $backup['iv'], $backup['tag']);
        $this->assertSame($backup['sha256'], hash('sha256', $plaintext));
        $snapshot = json_decode($plaintext, true); $this->assertCount(2, $snapshot['documents']['departments']);
        $this->assertArrayHasKey('archive_documents', $snapshot['indexes']);
        $this->assertCount(5, $this->units());
        $this->assertEqualsCanonicalizing(array_values(config('qms.departments')), $this->units()->pluck('departmentName')->all());
        $this->assertSame(1, Department::where('unitType', 'college_office')->count());
        $this->assertSame((string) $official->getKey(), (string) Department::where('departmentCode', 'CET-IT')->first()->getKey());
        $this->assertSame('CET', $official->fresh()->collegeName);
        $this->assertSame((string) $legacy->getKey(), (string) $user->fresh()->departmentId);
        $this->assertSame((string) $legacy->getKey(), (string) $old->fresh()->departmentId);
        $this->assertFalse($old->fresh()->ownershipVerified); $this->assertTrue($known->fresh()->ownershipVerified);
        $this->assertSame('legacy_unclassified', $legacy->fresh()->unitType);
        $this->assertTrue($migration->run(true)['alreadyApplied']); $this->assertSame(7, Department::count());
        $this->assertSame(1, DB::connection('mongodb')->getMongoDB()->migrations->countDocuments(['migration' => QmsArchiveMigration::NAME]));
        $this->assertGreaterThan(10, QmsCategory::where('provisional', true)->count());
        $this->assertGreaterThanOrEqual(5, count(iterator_to_array(DB::connection('mongodb')->getMongoDB()->archive_documents->listIndexes())));
        $super = $this->user($official, 'faculty_staff', 0);
        $this->actingAs($super)->getJson('/api/v1/departments')->assertOk()->assertJsonPath('meta.total', 5)->assertDontSee('Office of the Dean');
        $this->patchJson('/api/v1/users/'.$user->getKey(), ['fullName' => 'Maintained legacy account'])->assertOk();
        $this->assertSame((string) $legacy->getKey(), (string) $user->fresh()->departmentId);
        $canonicalUser = $this->user($official);
        $this->patchJson('/api/v1/users/'.$canonicalUser->getKey(), ['departmentId' => (string) $legacy->getKey()])->assertUnprocessable();
        $this->postJson('/api/v1/departments', ['departmentCode' => 'CET-NEW', 'departmentName' => 'Electrical Engineering', 'collegeName' => 'CET', 'campusName' => 'Claveria'])->assertCreated();
        $this->actingAs($user)->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonPath('ownershipReviewRequired', true)->assertJsonCount(0, 'units');
    }

    public function test_department_and_college_responsibilities_enforce_document_permissions_everywhere(): void
    {
        $this->migrate(); $units = $this->units(); $it = $units->last(); $first = $units->first();
        $deanOffice = Department::where('unitType', 'college_office')->firstOrFail();
        $college = College::firstOrFail(); $owner = $this->user($it);
        $outsideCollege = College::create(['collegeCode' => 'OTHER', 'collegeName' => 'Other college', 'isActive' => true]);
        $outside = Department::create(['departmentName' => 'Outside college unit', 'collegeName' => 'OTHER', 'collegeId' => $outsideCollege->getKey(), 'unitType' => 'academic_department', 'ownershipVerified' => true, 'isActive' => true]);
        foreach ([...$units, $deanOffice, $outside] as $unit) { $this->document($unit, $owner); }
        $restricted = $this->document($it, $owner, ['visibility' => 'restricted']);
        $foreign = ArchiveDocument::where('departmentId', new ObjectId((string) $outside->getKey()))->firstOrFail();
        foreach (['department_head', 'faculty_staff'] as $responsibility) {
            $user = $this->user($first, $responsibility);
            $this->actingAs($user)->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 1);
            $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(1, 'units')->assertJsonPath('total', 1);
            foreach (['', '/download', '/verify-checksum'] as $suffix) { $this->getJson('/api/v1/documents/'.$foreign->getKey().$suffix)->assertNotFound(); }
            $this->getJson('/api/v1/documents?search=Outside')->assertOk()->assertJsonPath('meta.total', 0);
            $this->getJson('/api/v1/documents?unitId='.$it->getKey())->assertOk()->assertJsonPath('meta.total', 0);
            $this->getJson('/api/v1/documents/'.$restricted->getKey())->assertNotFound();
            $this->patchJson('/api/v1/documents/organization/'.$user->getKey(), ['responsibility' => 'college_dean', 'collegeIds' => [(string) $college->getKey()], 'unitIds' => []])->assertForbidden();
        }
        foreach (['college_dean', 'college_secretary', 'cluster_administrator'] as $responsibility) {
            $user = $this->user($first, $responsibility, 1, ['archiveCollegeIds' => [$college->getKey()]]);
            $this->actingAs($user)->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 6);
            $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(6, 'units')->assertJsonPath('total', 6);
            $this->getJson('/api/v1/documents/'.$foreign->getKey())->assertNotFound();
            $this->getJson('/api/v1/documents/'.$restricted->getKey())->assertNotFound();
            $this->getJson('/api/v1/documents?search=Outside')->assertJsonPath('meta.total', 0);
        }
        $unscoped = $this->user($first, 'cluster_administrator', 1);
        $this->actingAs($unscoped)->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(0, 'units');
        $faculty = $this->user($it);
        $restricted->update(['accessUserIds' => [$faculty->getKey()]]);
        $this->actingAs($faculty)->getJson('/api/v1/documents/'.$restricted->getKey())->assertOk()->assertJsonPath('data.canManage', false)->assertJsonMissingPath('data.encryptedPath');
        $this->patchJson('/api/v1/documents/'.$restricted->getKey().'/permissions', ['visibility' => 'department', 'downloadAllowed' => true, 'accessUserIds' => []])->assertForbidden();
        $unverified = $this->document($it, $faculty, ['ownershipVerified' => false]);
        $this->getJson('/api/v1/documents/'.$unverified->getKey())->assertNotFound();
        $this->get('/auditee/documents')->assertOk()->assertSee('QMS Documents')->assertSee('qmsArchives');
    }

    public function test_physical_original_reference_upload_versions_and_controlled_downloads(): void
    {
        $this->migrate(); $unit = $this->units()->first(); $user = $this->leader($unit);
        $category = QmsCategory::where('unitType', 'academic_department')->whereNotNull('parentId')->firstOrFail();
        $data = ['purpose' => 'qms', 'unitId' => (string) $unit->getKey(), 'categoryId' => (string) $category->getKey(), 'title' => 'Signed faculty register', 'visibility' => 'department'];
        $this->actingAs($user);
        $physical = $this->postJson('/api/v1/documents/upload', $data + ['recordType' => 'physical-original', 'physicalLocation' => 'Office cabinet A', 'signatureStatus' => 'verified'])
            ->assertCreated()->assertJsonPath('data.signatureStatus', 'not_verified')->assertJsonPath('data.canDownload', false)->json('data._id');
        $this->getJson('/api/v1/documents/'.$physical.'/download')->assertNotFound();
        $reference = $this->postJson('/api/v1/documents/upload', $data + ['recordType' => 'digital-reference', 'documentReference' => 'QMS-REG-001'])
            ->assertCreated()->assertJsonPath('data.documentReference', 'QMS-REG-001')->json('data._id');
        $this->getJson('/api/v1/documents?search=QMS-REG-001')->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/documents?categoryId='.$category->parentId)->assertJsonPath('meta.total', 0);
        $bytes = "%PDF-1.4\nAuthorized QMS document";
        $fileData = $data + ['recordType' => 'file', 'copyAuthorized' => true, 'downloadAllowed' => true];
        $first = $this->post('/api/v1/documents/upload', $fileData + ['file' => UploadedFile::fake()->createWithContent('register.pdf', $bytes)], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.canDownload', true)->json('data._id');
        $archive = ArchiveDocument::findOrFail($first);
        $this->assertNotSame($bytes, file_get_contents($this->directory.'/'.$archive->encryptedPath));
        $this->get('/api/v1/documents/'.$first.'/download')->assertOk()->assertContent($bytes)->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson('/api/v1/documents/'.$first.'/verify-checksum')->assertOk()->assertJsonPath('isVerified', true);
        $this->getJson('/api/v1/documents/'.$first)->assertOk()->assertJsonPath('data.departmentId', (string) $unit->getKey())->assertJsonMissingPath('data.encryptionIv');
        $version = $this->post('/api/v1/documents/'.$first.'/versions', $fileData + ['file' => UploadedFile::fake()->createWithContent('register-v2.pdf', $bytes.' version 2')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.versionNumber', 2)->json('data._id');
        $this->getJson('/api/v1/documents/'.$version)->assertOk()->assertJsonCount(2, 'versions');
        $this->post('/api/v1/documents/'.$first.'/versions', $fileData + ['file' => UploadedFile::fake()->createWithContent('conflicting-version.pdf', $bytes)], ['Accept' => 'application/json'])->assertConflict();
        $this->get('/api/v1/documents/'.$first.'/download')->assertOk()->assertContent($bytes);
        $this->patchJson('/api/v1/documents/'.$version.'/permissions', ['visibility' => 'restricted', 'downloadAllowed' => false, 'accessUserIds' => []])->assertOk();
        $this->get('/api/v1/documents/'.$version.'/download')->assertOk();
        $this->getJson('/api/v1/documents/'.$version)->assertOk()->assertJsonPath('data.canDownload', true);
        $this->post('/api/v1/documents/upload', array_replace($fileData, ['copyAuthorized' => false, 'file' => UploadedFile::fake()->createWithContent('bad.pdf', $bytes)]), ['Accept' => 'application/json'])->assertUnprocessable();
        $this->post('/api/v1/documents/upload', $fileData + ['file' => UploadedFile::fake()->createWithContent('bad.pdf', 'not a PDF')], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertSame(4, ArchiveDocument::count());
    }

    public function test_auditors_require_explicit_assigned_evidence_and_cannot_browse_drafts(): void
    {
        $this->migrate(); $unit = $this->units()->first(); $owner = $this->user($unit); $auditor = $this->user($unit, 'faculty_staff', 2, ['assignedDepartmentIds' => [$unit->getKey()]]);
        $private = $this->document($unit, $owner, ['visibility' => 'restricted']); $draft = $this->document($unit, $owner);
        $audit = Audit::create(['departmentId' => $unit->getKey(), 'auditorId' => $auditor->getKey(), 'status' => 'draft',
            'items' => [], 'evidenceRequests' => [['draft' => ['archiveId' => (string) $draft->getKey()], 'responses' => []]]]);
        $this->actingAs($auditor)->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(1, 'units');
        $this->getJson('/api/v1/documents/'.$draft->getKey())->assertNotFound();
        $this->actingAs($this->leader($unit))->postJson('/api/v1/documents/'.$private->getKey().'/share', ['auditId' => (string) $audit->getKey()])->assertOk();
        $this->actingAs($auditor)->getJson('/api/v1/documents')->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson('/api/v1/documents/'.$private->getKey())->assertOk()->assertJsonPath('data.canManage', false);
        $this->getJson('/api/v1/documents/'.$private->getKey())->assertJsonCount(0, 'accessOptions.accounts')->assertJsonCount(0, 'accessOptions.audits');
        $this->getJson('/api/v1/documents?search='.$draft->fileCode)->assertJsonPath('meta.total', 0);
        $this->postJson('/api/v1/documents/'.$private->getKey().'/share', ['auditId' => (string) $audit->getKey()])->assertForbidden();
        $this->actingAs($this->leader($unit))->deleteJson('/api/v1/documents/'.$private->getKey().'/share/'.$audit->getKey())->assertOk();
        $this->actingAs($auditor)->getJson('/api/v1/documents/'.$private->getKey())->assertNotFound();
        $audit->update(['evidenceRequests' => [['responses' => [['archiveId' => (string) $draft->getKey()]]]]]);
        $this->getJson('/api/v1/documents/'.$draft->getKey())->assertOk();
        $audit->update(['status' => 'revoked']);
        $this->actingAs($auditor)->getJson('/api/v1/documents/'.$draft->getKey())->assertNotFound();
        $super = $this->user($unit, 'faculty_staff', 0);
        $this->actingAs($super)->getJson('/api/v1/documents/organization')->assertForbidden();
        $this->actingAs($this->leader($unit))->patchJson('/api/v1/documents/organization/'.$auditor->getKey(), ['responsibility' => 'college_dean', 'collegeIds' => [(string) $unit->collegeId], 'unitIds' => []])->assertUnprocessable();
        $this->patchJson('/api/v1/documents/organization/'.$owner->getKey(), ['responsibility' => 'college_secretary', 'collegeIds' => [(string) $unit->collegeId], 'unitIds' => []])->assertOk();
        $this->assertSame(3, $owner->fresh()->roleId);
        $otherUnit = $this->units()->skip(1)->first();
        $this->patchJson('/api/v1/documents/organization/'.$owner->getKey(), ['responsibility' => 'department_head', 'collegeIds' => [], 'unitIds' => [(string) $unit->getKey(), (string) $otherUnit->getKey()]])->assertUnprocessable();
        $this->patchJson('/api/v1/documents/organization/'.$owner->getKey(), ['responsibility' => 'department_head', 'collegeIds' => [], 'unitIds' => [(string) $otherUnit->getKey()]])->assertOk();
        $this->actingAs($owner->fresh())->getJson('/api/v1/documents/tree')->assertOk()->assertJsonCount(1, 'units')->assertJsonPath('units.0._id', (string) $otherUnit->getKey());
        $this->getJson('/api/v1/documents/'.$private->getKey())->assertNotFound();
    }
}
