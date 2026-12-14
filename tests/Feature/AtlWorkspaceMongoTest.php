<?php

namespace Tests\Feature;

use App\Models\{ArchiveDocument, Audit, ComplianceCheck, Department, Notification, User};
use Illuminate\Support\Facades\{DB, File};
use Illuminate\Support\Str;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class AtlWorkspaceMongoTest extends TestCase
{
    use \Tests\Support\ConfiguresPilotRegistry;
    private ?string $databaseName = null;
    private ?string $directory = null;
    private $units;
    private User $admin;
    private User $auditor;
    private User $auditee;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') { $this->markTestSkipped('Uses an isolated MongoDB database.'); }
        $this->databaseName = 'ct_atl_test_'.bin2hex(random_bytes(6));
        $this->directory = storage_path('framework/testing/'.$this->databaseName);
        config(['database.connections.mongodb.database' => $this->databaseName, 'system.path' => $this->directory.'/system']);
        DB::purge('mongodb');
        $this->assertSame($this->databaseName, DB::connection('mongodb')->getMongoDB()->getDatabaseName());
        $this->withoutVite();
        $this->units = collect(config('qms.departments'))->map(fn ($name, $code) => Department::create([
            'departmentCode' => $code, 'departmentName' => $name, 'collegeName' => 'CET', 'unitType' => 'academic_department',
            'ownershipVerified' => true, 'isActive' => true,
        ]))->values();
        $this->configurePilotRegistry($this->units);
        $this->admin = $this->account(1);
        $this->auditor = $this->account(2);
        $this->auditee = $this->account(3);
    }

    protected function tearDown(): void
    {
        if ($this->databaseName) {
            $db = DB::connection('mongodb')->getMongoDB();
            if ($db->getDatabaseName() === $this->databaseName && str_starts_with($this->databaseName, 'ct_atl_test_')) { $db->drop(); }
            DB::purge('mongodb');
        }
        if ($this->directory && is_dir($this->directory)) {
            $resolved = realpath($this->directory); $root = realpath(storage_path('framework/testing'));
            if ($resolved && $root && str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)) { File::deleteDirectory($resolved); }
        }
        parent::tearDown();
    }

    private function account(int $role): User
    {
        $home = $role === 2 ? $this->units->get(1, $this->units->first()) : $this->units->first();
        return User::create(['fullName' => 'ATL test '.$role, 'roleId' => $role, 'isActive' => true,
            'departmentId' => $home->getKey(), 'assignedDepartmentIds' => [$this->units->first()->getKey()]]);
    }

    private function items(array $results = ['C', 'N', 'O']): array
    {
        return array_map(fn ($result) => ['id' => 'question-'.$result, 'question' => 'Question '.$result, 'result' => $result,
            'remarks' => 'Auditor factual remarks '.$result, 'finding' => $result === 'N' ? 'Recorded finding' : null,
            'evidence' => [['method' => 'physical-original', 'reference' => 'Permitted reference', 'notes' => 'Original reviewed', 'signature' => 'verified']]], $results);
    }

    private function audit(string $status = 'submitted', array $extra = []): Audit
    {
        $items = $extra['items'] ?? $this->items();
        $submissionId = (string) Str::uuid();
        $submission = ['id' => $submissionId, 'number' => 1, 'hash' => hash('sha256', json_encode($items)),
            'submittedBy' => (string) $this->auditor->getKey(), 'submittedAt' => now()->utc()->toIso8601String(),
            'auditVersion' => 1, 'items' => $items, 'evidenceRequests' => [], 'interviews' => [], 'referenceRevisions' => []];
        return Audit::create($extra + ['auditCode' => 'ATL-'.bin2hex(random_bytes(3)), 'title' => 'Assigned audit', 'scope' => 'Process scope',
            'criteria' => 'ISO criterion', 'departmentId' => $this->units->first()->getKey(), 'departmentName' => $this->units->first()->departmentName,
            'auditorId' => $this->auditor->getKey(), 'reviewerId' => $this->admin->getKey(), 'version' => 1,
            'status' => $status, 'schedule' => '2026-11-10', 'items' => $items,
            'resultSubmissions' => [$submission], 'currentSubmissionId' => $submissionId, 'submittedResultHash' => $submission['hash'],
            'history' => [['action' => 'submit', 'at' => now()->toIso8601String(), 'actor' => (string) $this->auditor->getKey(), 'previousItems' => [], 'previousStatus' => 'ready']]]);
    }

    private function car(array $extra = []): ComplianceCheck
    {
        return ComplianceCheck::create($extra + ['checkCode' => 'CAR-'.bin2hex(random_bytes(3)), 'departmentId' => $this->units->first()->getKey(),
            'auditorId' => $this->auditor->getKey(), 'auditeeId' => $this->auditee->getKey(), 'result' => 'non_compliant',
            'correctiveStatus' => 'open', 'dueDate' => now()->subDays(2), 'statusHistory' => []]);
    }

    public function test_each_role_dashboard_filters_by_iqa_and_keeps_linked_cars_with_the_source_audit(): void
    {
        $entry = fn () => ['id' => (string) Str::uuid(), 'auditeeId' => (string) $this->auditee->getKey(),
            'description' => 'Evidence request', 'status' => 'requested'];
        $older = $this->audit('submitted', ['cycle' => 'Internal Quality Audit August 2026',
            'schedule' => '2026-08-10', 'evidenceRequests' => [$entry()]]);
        $current = $this->audit('accepted', ['cycle' => 'Internal Quality Audit November 2026', 'evidenceRequests' => [
            $entry() + ['itemId' => 'question-C', 'published' => ['result' => 'C', 'at' => now()->addSecond()->utc()->toIso8601String()]],
        ]]);
        $legacy = $this->audit('ready', ['schedule' => '2026-11-11']);
        $olderCar = $this->car();
        $olderCar->forceFill(['sourceAuditId' => $older->getKey()])->save();
        $this->car(['correctiveStatus' => 'closed'])->forceFill(['sourceAuditId' => $current->getKey()])->save();
        $this->car();
        foreach ([
            ['title' => 'August evidence activity', 'destination' => '/auditee/evidence-requests#request-'.$older->evidenceRequests[0]['id']],
            ['title' => 'August corrective activity', 'relatedCheckId' => $olderCar->getKey()],
            ['title' => 'November result activity', 'dedupeKey' => 'published:'.$current->evidenceRequests[0]['id']],
            ['title' => 'General inbox activity'],
        ] as $notification) {
            Notification::create($notification + ['recipientUserId' => $this->auditee->getKey()]);
        }
        $foreign = $this->account(1);
        $this->audit('ready', ['cycle' => 'Private Audit Cycle', 'reviewerId' => $foreign->getKey(),
            'auditorId' => $this->account(2)->getKey()]);

        $latest = $this->actingAs($this->admin)->getJson('/api/v1/admin/workspace?cycle=latest')->assertOk()
            ->assertJsonPath('data.assignmentTotal', 2)->assertJsonPath('data.stats.openCars', 0)
            ->assertJsonPath('data.auditFilter.options.0.label', 'IQA · November 2026')->assertDontSee('Private Audit Cycle');
        $olderCycle = $latest->json('data.auditFilter.options.1.value');
        $this->getJson('/api/v1/admin/workspace?cycle='.$olderCycle)->assertOk()
            ->assertJsonPath('data.assignmentTotal', 1)->assertJsonPath('data.stats.pendingReviews', 1)
            ->assertJsonPath('data.stats.openCars', 1);

        $this->actingAs($this->auditor)->getJson('/api/v1/auditor/metrics?cycle=latest')->assertOk()
            ->assertJsonPath('data.assignedAudits', 2)->assertJsonPath('data.closedCars', 1)
            ->assertJsonFragment(['id' => (string) $legacy->getKey()])->assertDontSee('Private Audit Cycle');
        $this->getJson('/api/v1/auditor/metrics?cycle='.$olderCycle)->assertOk()
            ->assertJsonPath('data.assignedAudits', 1)->assertJsonPath('data.openCars', 1);
        $this->getJson('/api/v1/auditor/metrics?cycle=undated')->assertOk()
            ->assertJsonPath('data.assignedAudits', 0)->assertJsonPath('data.openCars', 1);

        $this->actingAs($this->auditee)->get('/auditee/dashboard')->assertOk()
            ->assertSee('IQA · November 2026')->assertViewHas('published', fn ($rows) => $rows->count() === 1)
            ->assertViewHas('checks', fn ($rows) => $rows->count() === 1 && $rows->first()->correctiveStatus === 'closed')
            ->assertSee('November result activity')->assertDontSee('August evidence activity')->assertDontSee('General inbox activity');
        $this->get('/auditee/dashboard?cycle='.$olderCycle)->assertOk()
            ->assertViewHas('published', fn ($rows) => $rows->isEmpty())
            ->assertViewHas('requests', fn ($rows) => $rows->pluck('auditCode')->all() === [$older->auditCode])
            ->assertSee('August evidence activity')->assertSee('August corrective activity')->assertDontSee('November result activity');
        $this->get('/auditee/dashboard?cycle=all')->assertOk()
            ->assertSee('August evidence activity')->assertSee('November result activity')->assertSee('General inbox activity');
    }

    public function test_auditee_dashboard_counts_visible_results_cars_and_pending_evidence_by_iqa(): void
    {
        $auditeeId = (string) $this->auditee->getKey();
        $shared = fn (string $result) => ['auditeeId' => $auditeeId, 'result' => $result,
            'question' => 'Shared question', 'criterion' => 'Shared criterion', 'finding' => '', 'remarks' => 'Shared remarks'];
        $currentItems = $this->items(['C', 'O']);
        $currentItems[0]['sharedEvaluation'] = $shared('C');
        $currentItems[1]['sharedEvaluation'] = $shared('O');
        $current = $this->audit('ready', ['cycle' => 'December 2026', 'schedule' => '2026-12-10', 'items' => $currentItems]);
        $older = $this->audit('submitted', ['cycle' => 'November 2026', 'evidenceRequests' => [[
            'id' => (string) Str::uuid(), 'auditeeId' => $auditeeId,
            'description' => 'Awaiting auditor review', 'status' => 'response_submitted',
        ], [
            'id' => (string) Str::uuid(), 'auditeeId' => $auditeeId,
            'description' => 'Already reviewed evidence', 'status' => 'reviewed',
        ]]]);
        $this->car(['correctiveStatus' => 'officially_closed'])->forceFill([
            'sourceAuditId' => $current->getKey(), 'sourceItemId' => 'question-C',
        ])->save();
        $this->car(['correctiveStatus' => 'awaiting_verification'])->forceFill(['sourceAuditId' => $older->getKey()])->save();
        $this->car(['correctiveStatus' => 'proposed'])->forceFill(['sourceAuditId' => $older->getKey()])->save();

        $assertCounts = function ($response, array $counts): void {
            $response->assertOk();
            $document = new \DOMDocument();
            @$document->loadHTML($response->getContent());
            $metrics = (new \DOMXPath($document))->query('//*[contains(concat(" ", normalize-space(@class), " "), " metric-number ")]');
            $this->assertSame($counts, array_map(fn ($node) => (int) $node->textContent, iterator_to_array($metrics)));
        };
        $latest = $this->actingAs($this->auditee)->get('/auditee/dashboard');
        $assertCounts($latest, [2, 0, 0, 1]);
        $latest->assertSee('Audit results: 1 compliant, 0 non-conforming, 1 observations; 2 total')
            ->assertDontSee('Awaiting auditor review');

        $november = $this->get('/auditee/dashboard?cycle='.sha1('november 2026|'));
        $assertCounts($november, [1, 1, 1, 0]);
        $november->assertSee('Audit results: 0 compliant, 1 non-conforming, 0 observations; 1 total')
            ->assertSee('Awaiting auditor review')->assertDontSee('Already reviewed evidence')
            ->assertSee("You're up to date", false);
        $assertCounts($this->get('/auditee/dashboard?cycle=all'), [3, 1, 1, 1]);
    }

    public function test_auditee_results_use_the_latest_visible_evaluation_and_sort_before_paginating(): void
    {
        $recipient = (string) $this->auditee->getKey();
        $items = $this->items(['C']);
        $items[0]['sharedEvaluation'] = ['auditeeId' => $recipient, 'result' => 'O', 'question' => 'Shared question',
            'criterion' => 'Shared criterion', 'finding' => '', 'remarks' => 'New shared evaluation',
            'at' => now()->utc()->toIso8601String(), 'version' => 5];
        $this->audit('accepted', ['auditCode' => 'Z-WORKSPACE', 'items' => $items, 'evidenceRequests' => [[
            'id' => (string) Str::uuid(), 'auditeeId' => $recipient, 'itemId' => 'question-C',
            'published' => ['result' => 'C', 'summary' => 'Older accepted result', 'version' => 4,
                'at' => now()->addSecond()->utc()->toIso8601String()],
        ]]]);
        $this->car(['checkCode' => 'A-LEGACY']);

        $this->actingAs($this->auditee)->get('/auditee/my-findings?result=observation')->assertOk()
            ->assertSee('New shared evaluation')->assertDontSee('Older accepted result')
            ->assertViewHas('resultRows', fn ($rows) => $rows->total() === 1 && $rows->first()['data']['result'] === 'O');
        $this->get('/auditee/my-findings?sort=item_asc&perPage=1')->assertOk()
            ->assertSee('A-LEGACY')->assertDontSee('Z-WORKSPACE');
        $this->get('/auditee/my-findings?sort=item_asc&perPage=1&page=2')->assertOk()
            ->assertSee('Z-WORKSPACE')->assertDontSee('A-LEGACY');
        $this->get('/auditee/my-findings?sort=result_desc&perPage=1')->assertOk()->assertSee('Z-WORKSPACE');
        $this->get('/auditee/my-findings?sort=status_desc&perPage=1')->assertOk()->assertSee('A-LEGACY');
    }

    public function test_auditee_sees_published_plan_coverage_before_their_unit_has_a_scheduled_assignment(): void
    {
        $older = $this->audit('ready', ['cycle' => 'November 2026', 'evidenceRequests' => [[
            'id' => (string) Str::uuid(), 'auditeeId' => (string) $this->auditee->getKey(),
            'description' => 'November evidence for this auditee', 'status' => 'requested',
        ]]]);
        $homeUnit = (string) $this->units->first()->getKey();
        $otherUnit = (string) $this->units->get(1)->getKey();
        $plan = (new ArchiveDocument(['title' => 'December plan']))->forceFill([
            'auditPlan' => ['status' => 'published'],
            'assignmentAuthorization' => ['status' => 'published', 'unitIds' => [$homeUnit, $otherUnit],
                'cycle' => 'Internal Quality Audit December 2026', 'iqaNumber' => '12-07-26', 'scheduleStart' => '2026-12-10'],
        ]);
        $plan->save();
        $this->audit('draft', ['cycle' => 'Internal Quality Audit December 2026', 'iqaNumber' => '12-07-26',
            'schedule' => '2026-12-10', 'departmentId' => $this->units->get(1)->getKey(), 'planId' => $plan->getKey(),
            'publicationAssignmentKey' => hash('sha256', 'december other unit')]);
        foreach ([['published', $otherUnit], ['draft', $homeUnit]] as [$status, $unitId]) {
            (new ArchiveDocument(['title' => 'January plan']))->forceFill([
                'auditPlan' => ['status' => $status],
                'assignmentAuthorization' => ['status' => $status, 'unitIds' => [$unitId], 'cycle' => 'January 2027', 'scheduleStart' => '2027-01-05'],
            ])->save();
        }
        $this->audit('ready', ['cycle' => 'Unpublished January', 'schedule' => '2027-01-05']);
        $this->audit('revoked', ['cycle' => 'Revoked January', 'schedule' => '2027-01-06',
            'publicationAssignmentKey' => hash('sha256', 'revoked')]);
        $this->audit('draft', ['cycle' => 'Other unit January', 'schedule' => '2027-01-07',
            'departmentId' => $this->units->get(1)->getKey(), 'publicationAssignmentKey' => hash('sha256', 'other unit')]);

        $this->actingAs($this->auditee)->get('/auditee/dashboard')->assertOk()
            ->assertViewHas('auditFilter', fn ($filter) => $filter['selected'] === $filter['options'][0]['value']
                && array_column($filter['options'], 'label') === ['IQA · December 2026 · 12-07-26', 'IQA · November 2026', 'All audits'])
            ->assertViewHas('requests', fn ($requests) => $requests->isEmpty())
            ->assertViewHas('published', fn ($results) => $results->isEmpty());

        $this->get('/auditee/dashboard?cycle='.sha1('november 2026|'))->assertOk()
            ->assertViewHas('requests', fn ($requests) => $requests->pluck('auditCode')->all() === [$older->auditCode]);
    }

    public function test_workspace_compliance_includes_offices_and_uses_accepted_results(): void
    {
        $office = $this->units->last();
        $office->forceFill(['unitType' => 'office', 'departmentName' => 'Quality Assurance Office'])->save();
        $this->audit('accepted', ['departmentId' => $office->getKey(), 'items' => $this->items(['C', 'O'])]);
        $this->audit('submitted', ['departmentId' => $office->getKey(), 'items' => $this->items(['N'])]);
        $rows = $this->actingAs($this->admin)->getJson('/api/v1/admin/workspace')->assertOk()
            ->json('data.departmentCompliance');
        $row = collect($rows)->firstWhere('id', (string) $office->getKey());
        $this->assertSame('Quality Assurance Office', $row['name']);
        $this->assertSame(1, $row['completedAudits']);
        $this->assertSame(100, $row['percentage']);
    }

    public function test_dashboard_uses_scoped_real_audits_and_deadlines_and_five_departments(): void
    {
        $this->audit('ready'); $submitted = $this->audit(); $this->audit('returned'); $this->audit('accepted');
        $this->audit('accepted', ['departmentId' => $this->units[1]->getKey(), 'items' => $this->items(['O'])]);
        $other = $this->account(1); $this->audit('submitted', ['reviewerId' => $other->getKey(), 'title' => 'PRIVATE OTHER REVIEW']);
        $outside = Department::create(['collegeName' => 'OTHER', 'departmentName' => 'Outside', 'isActive' => true]);
        $this->audit('submitted', ['departmentId' => $outside->getKey(), 'title' => 'PRIVATE OUTSIDE']);
        $this->car(); $this->car(['correctiveStatus' => 'in_progress']); $this->car(['dueDate' => null]);
        $this->car(['correctiveStatus' => 'closed', 'statusHistory' => [['status' => 'closed', 'remarks' => 'Verified']]]);
        $this->car(['departmentId' => $outside->getKey()]);
        $response = $this->actingAs($this->admin)->getJson('/api/v1/admin/workspace')->assertOk()
            ->assertJsonPath('data.stats.activeAudits', 3)->assertJsonPath('data.stats.pendingReviews', 1)
            ->assertJsonPath('data.stats.openCars', 3)->assertJsonPath('data.stats.overdueCars', 2)
            ->assertJsonPath('data.people.auditors', 1)->assertJsonPath('data.people.auditees', 1)
            ->assertJsonCount(5, 'data.departmentCompliance')->assertJsonCount(4, 'data.attention')
            ->assertJsonCount(5, 'data.assignments')->assertDontSee('PRIVATE OTHER REVIEW')->assertDontSee('PRIVATE OUTSIDE');
        $comparison = collect($response->json('data.departmentCompliance'))->keyBy('id');
        $this->assertSame(50, $comparison[(string) $this->units[0]->getKey()]['percentage']);
        $this->assertNull($comparison[(string) $this->units[1]->getKey()]['percentage']);
        $this->get('/audits?view=reviews&status=submitted')->assertOk()->assertSee($submitted->auditCode)->assertDontSee('PRIVATE OTHER REVIEW');
        $this->getJson('/api/v1/reports')->assertOk()->assertJsonPath('data.activeAudits', 3)->assertJsonPath('data.deptCompliance.0.assessedChecks', 4)
            ->assertJsonStructure(['data' => ['deptCompliance' => [['assessedChecks']], 'monthlyComplianceTrend' => [['assessedChecks']]]]);
        $this->assertSame(5, Department::where('unitType', 'academic_department')->count());
    }

    public function test_dashboard_assignment_page_sizes_preserve_scope_and_clamp_stale_pages(): void
    {
        for ($i = 0; $i < 12; $i++) { $this->audit('ready', ['title' => 'Paged audit '.$i]); }
        $other = $this->account(1);
        $this->audit('ready', ['reviewerId' => $other->getKey(), 'title' => 'PRIVATE OTHER REVIEW']);
        $first = $this->actingAs($this->admin)->getJson('/api/v1/admin/workspace')->assertOk()
            ->assertJsonCount(5, 'data.assignments')->assertJsonPath('data.assignmentTotal', 12)
            ->assertJsonPath('data.assignmentPage', 1)->assertJsonPath('data.assignmentPages', 3)
            ->assertDontSee('PRIVATE OTHER REVIEW')->json('data.assignments');
        $second = $this->getJson('/api/v1/admin/workspace?page=2&perPage=5')->assertOk()
            ->assertJsonCount(5, 'data.assignments')->assertJsonPath('data.assignmentPage', 2)->json('data.assignments');
        $this->assertEmpty(array_intersect(array_column($first, 'id'), array_column($second, 'id')));
        $this->getJson('/api/v1/admin/workspace?perPage=10')->assertOk()
            ->assertJsonCount(10, 'data.assignments')->assertJsonPath('data.assignmentPages', 2);
        $this->getJson('/api/v1/admin/workspace?page=99&perPage=10')->assertOk()
            ->assertJsonCount(2, 'data.assignments')->assertJsonPath('data.assignmentPage', 2);
        foreach ([20, 50, 100] as $size) {
            $this->getJson('/api/v1/admin/workspace?perPage='.$size)->assertOk()
                ->assertJsonCount(12, 'data.assignments')->assertJsonPath('data.assignmentPages', 1)
                ->assertDontSee('PRIVATE OTHER REVIEW');
        }
        $this->getJson('/api/v1/admin/workspace?perPage=101')->assertUnprocessable();
        Audit::query()->delete();
        $this->getJson('/api/v1/admin/workspace?page=2')->assertOk()
            ->assertJsonCount(0, 'data.assignments')->assertJsonPath('data.assignmentPage', 1)
            ->assertJsonPath('data.assignmentPages', 1)->assertJsonPath('data.assignmentTotal', 0);
    }

    public function test_popup_and_decisions_preserve_evaluations_and_record_review_history(): void
    {
        $audit = $this->audit();
        $allowed = ArchiveDocument::create(['title' => 'Authorized file', 'departmentId' => $audit->departmentId, 'ownershipVerified' => true, 'recordType' => 'file',
            'uploadedByUserId' => $this->admin->getKey(), 'visibility' => 'owner']);
        $denied = ArchiveDocument::create(['title' => 'SECRET DENIED TITLE', 'departmentId' => $audit->departmentId, 'ownershipVerified' => false, 'recordType' => 'file']);
        $audit->update(['planArchiveIds' => [$allowed->getKey(), $denied->getKey()]]);
        $detail = $this->actingAs($this->admin)->get('/audits/'.$audit->getKey().'?review=1')->assertOk()
            ->assertSee('Question C')->assertSee('Question N')->assertSee('Question O')->assertSee('Auditor factual remarks')
            ->assertSee('Recorded finding')->assertSee('Original reviewed')->assertSee('Submission and Review History')
            ->assertSee('atl-review-layout')->assertSee('role="tablist"', false)->assertSee('role="tabpanel"', false)
            ->assertSee('Review Summary')->assertSee('Checklist progress')->assertSee('Linked CARs')->assertSee('ATL Review Decision')
            ->assertSee('Authorized file')->assertDontSee('Preview')->assertDontSee('SECRET DENIED TITLE')->assertSee('Accept Results');
        if (getenv('WRITE_REVIEW_UI_FIXTURES') === '1') {
            $directory = storage_path('framework/testing/audit-reviews'); File::ensureDirectoryExists($directory);
            File::put($directory.'/review.html', $detail->getContent());
            File::put($directory.'/modal.html', view('components.atl-review-modal')->render());
        }
        $items = $audit->fresh()->items;
        $this->postJson('/audits/'.$audit->getKey(), ['action' => 'evaluate', 'version' => 1, 'item' => 0, 'result' => 'N', 'remarks' => 'Overwrite'])->assertForbidden();
        $this->postJson('/audits/'.$audit->getKey(), ['action' => 'accept', 'version' => 1, 'reviewNotes' => 'Accepted with recorded review', 'items' => []])->assertOk();
        $this->assertSame($items, $audit->fresh()->items);
        $this->assertSame('accepted', $audit->fresh()->status);
        $this->assertSame('accept', collect($audit->fresh()->history)->last()['action']);
        $this->assertSame($items, collect($audit->fresh()->history)->last()['previousItems']);
        $this->get('/audits/'.$audit->getKey().'?review=1')->assertOk()->assertDontSee('data-atl-review-form', false)->assertSee('Accepted with recorded review');
        $this->postJson('/audits/'.$audit->getKey(), ['action' => 'return', 'version' => 2, 'reviewNotes' => 'Invalid repeat'])->assertForbidden();
    }

    public function test_return_revision_resubmission_and_stale_conflicts_follow_existing_workflow(): void
    {
        $audit = $this->audit();
        $url = '/audits/'.$audit->getKey();
        $this->actingAs($this->admin)->postJson($url, ['action' => 'return', 'version' => 1, 'reviewNotes' => 'Clarify finding'])->assertOk();
        $this->actingAs($this->auditor)->postJson($url, ['action' => 'evaluate', 'version' => 2, 'item' => 1, 'result' => 'N', 'remarks' => 'Clarified finding', 'finding' => 'Confirmed finding'])->assertOk();
        $this->postJson($url, ['action' => 'submit', 'version' => 3])->assertOk();
        $this->actingAs($this->admin)->get($url.'?review=1')->assertOk()->assertSee('Revised since return')->assertSee('Clarified finding');
        $this->get('/audits?view=reviews')->assertOk()->assertSee('Resubmission');
        $this->actingAs($this->admin)->postJson($url, ['action' => 'accept', 'version' => 1, 'reviewNotes' => 'Stale review'])->assertStatus(409);
        $this->assertSame('submitted', $audit->fresh()->status);
        $this->postJson($url, ['action' => 'accept', 'version' => 4, 'reviewNotes' => 'Reviewed revised submission'])->assertOk();
        $this->assertSame('Clarified finding', $audit->fresh()->items[1]['remarks']);
    }

    public function test_review_queue_filters_submission_order_and_real_counts(): void
    {
        $first = $this->audit('submitted', ['auditCode' => 'OLDEST-REVIEW', 'history' => [['action' => 'submit', 'at' => '2026-01-01T00:00:00Z']]]);
        $second = $this->audit('submitted', ['auditCode' => 'NEWEST-REVIEW', 'history' => [['action' => 'submit', 'at' => '2026-02-01T00:00:00Z']]]);
        $returned = $this->audit('returned'); $accepted = $this->audit('accepted');
        $queue = $this->actingAs($this->admin)->get('/audits?view=reviews')->assertOk()->assertSeeInOrder(['OLDEST-REVIEW', 'NEWEST-REVIEW'])
            ->assertViewHas('counts', ['submitted' => 2, 'returned' => 1, 'accepted' => 1]);
        if (getenv('WRITE_REVIEW_UI_FIXTURES') === '1') {
            $directory = storage_path('framework/testing/audit-reviews'); File::ensureDirectoryExists($directory);
            File::put($directory.'/queue.html', $queue->getContent());
        }
        $this->get('/audits?view=reviews&search=OLDEST')->assertOk()->assertSee($first->auditCode)->assertDontSee($second->auditCode);
        $this->get('/audits?view=reviews&status=returned')->assertOk()->assertSee($returned->auditCode)->assertDontSee($accepted->auditCode);
        $this->get('/audits?view=reviews&status=accepted')->assertOk()->assertSee($accepted->auditCode)->assertDontSee($returned->auditCode);
        $this->get('/audits?view=reviews&auditorId='.new ObjectId)->assertOk()->assertSee('No audits match this queue');
        $this->get('/audits?view=reviews&departmentId='.$this->units[1]->getKey())->assertOk()->assertSee('No audits match this queue');
        $this->get('/audits?view=reviews&planId='.new ObjectId)->assertOk()->assertSee('No audits match this queue');
    }

    public function test_mobile_sync_sends_only_authorized_queue_changes(): void
    {
        $a = $this->audit('submitted', ['auditCode' => 'FIRST']);
        $b = $this->audit('submitted', ['auditCode' => 'SECOND']);
        $url = '/api/v1/admin/audit-reviews';
        $plain = $this->actingAs($this->admin)->getJson($url)->assertOk()->json();
        $first = $this->getJson($url, ['X-CT-Sync' => 'v1'])->assertOk()->json();
        $this->assertSame($plain, $first['body']);
        $header = ['X-CT-Sync' => implode(',', ['v1', $first['ctSyncV1'], ...array_column($first['rows'], 1)])];
        $this->getJson($url, $header)->assertExactJson(['ctSyncV1' => $first['ctSyncV1']]);
        $a->update(['title' => 'Revised title']);
        $changed = $this->getJson($url, $header)->assertOk()->json();
        $this->assertCount(2, $changed['body']['data']['records']);
        $this->assertSame(['Revised title'], array_column($changed['body']['data']['records'], 'title'));
        $b->update(['reviewerId' => $this->account(1)->getKey()]);
        $this->getJson($url, $header)->assertOk()->assertJsonCount(1, 'body.data.records');
        $this->actingAs($this->auditor)->getJson($url, $header)->assertForbidden();
    }

    public function test_mobile_review_queue_and_detail_use_the_same_assigned_reviewer_scope(): void
    {
        $audit = $this->audit('submitted', ['auditCode' => 'MOBILE-REVIEW']);
        $anotherReviewer = $this->account(1);
        $this->audit('submitted', ['auditCode' => 'OTHER-REVIEW', 'reviewerId' => $anotherReviewer->getKey()]);
        $url = '/api/v1/admin/audit-reviews';
        $id = (string) $audit->getKey();

        $this->actingAs($this->admin)->getJson($url)->assertOk()
            ->assertJsonPath('data.counts.submitted', 1)
            ->assertJsonPath('data.records.0.code', 'MOBILE-REVIEW');
        $this->getJson($url.'/'.$id)->assertOk()
            ->assertJsonPath('data.id', $id)
            ->assertJsonPath('data.status', 'submitted')
            ->assertJsonStructure(['data' => ['items', 'attachments', 'history', 'progress']]);
        $decision = $url.'/'.$id.'/decision';
        $this->postJson($decision, ['action' => 'add', 'version' => 1])->assertUnprocessable();
        $this->postJson($decision, ['action' => 'return', 'version' => 1, 'reviewNotes' => 'fix'])->assertUnprocessable();
        $this->actingAs($anotherReviewer)->getJson($url.'/'.$id)->assertNotFound();
        $this->postJson($decision, ['action' => 'accept', 'version' => 1])->assertNotFound();
        $this->actingAs($this->admin)->postJson($decision, ['action' => 'accept', 'version' => 1])->assertOk();
        $this->getJson($url.'/'.$id)->assertOk()->assertJsonPath('data.status', 'accepted')
            ->assertJsonStructure(['data' => ['version', 'owners', 'deliberation' => ['summary', 'decisions']]]);
        $path = $url.'/'.$id;
        $this->postJson($path.'/deliberation', [
            'version' => $audit->fresh()->version, 'submissionId' => $audit->currentSubmissionId,
            'summary' => 'The review team confirmed the evidence.', 'status' => 'draft',
            'decisions' => [['itemId' => 'question-N', 'decision' => 'confirmed']],
        ])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.deliberation.decisions.0.itemId', 'question-N');
        $this->postJson($path.'/cars', [
            'version' => $audit->fresh()->version, 'submissionId' => $audit->currentSubmissionId,
            'itemId' => 'question-N', 'auditeeId' => (string) $this->auditee->getKey(),
        ])->assertOk();
        $this->getJson($path)->assertOk()->assertJsonPath('data.items.1.car.needsOwner', false);
        $this->actingAs($this->auditor)->postJson($decision, ['action' => 'accept', 'version' => 1])->assertForbidden();
        $this->actingAs($this->auditor)->getJson($url)->assertForbidden();
        $this->getJson($url.'/'.$id)->assertForbidden();
    }

    public function test_revision_requires_meaningful_notes_and_acceptance_preserves_cars(): void
    {
        $audit = $this->audit(); $car = $this->car(); $url = '/audits/'.$audit->getKey();
        foreach (['', '   ', 'fix', '123456789012'] as $notes) {
            $this->actingAs($this->admin)->postJson($url, ['action' => 'return', 'version' => 1, 'reviewNotes' => $notes])->assertUnprocessable();
        }
        $this->assertSame('submitted', $audit->fresh()->status);
        $this->postJson($url, ['action' => 'accept', 'version' => 1])->assertOk();
        $this->postJson($url, ['action' => 'return', 'version' => 1, 'reviewNotes' => 'Concurrent stale decision'])->assertConflict();
        $this->assertSame('open', $car->fresh()->correctiveStatus);
        $this->assertSame(1, collect($audit->fresh()->history)->where('action', 'accept')->count());
    }

    public function test_other_reviewers_roles_and_departments_cannot_read_or_decide(): void
    {
        $audit = $this->audit(); $url = '/audits/'.$audit->getKey();
        $this->actingAs($this->account(1))->get($url.'?review=1')->assertNotFound();
        $this->postJson($url, ['action' => 'accept', 'version' => 1, 'reviewNotes' => 'Not assigned'])->assertNotFound();
        foreach ([0, 2, 3] as $role) {
            $this->actingAs($this->account($role))->getJson('/api/v1/admin/workspace')->assertForbidden();
            $this->get($url.'?review=1')->assertStatus($role === 2 ? 404 : 403);
        }
        $this->actingAs($this->auditor)->get($url.'?review=1')->assertForbidden();
        $this->postJson($url, ['action' => 'accept', 'version' => 1, 'reviewNotes' => 'Auditor cannot accept'])->assertForbidden();
        $this->assertSame('submitted', $audit->fresh()->status);
    }

    public function test_car_monitoring_is_read_only_and_keeps_verification_and_evidence_scoped(): void
    {
        $car = $this->car(['correctiveStatus' => 'in_progress', 'statusHistory' => [['status' => 'in_progress', 'remarks' => 'Verification pending', 'timestamp' => now()->toIso8601String()]]]);
        $closed = $this->car(['correctiveStatus' => 'closed', 'statusHistory' => [['status' => 'closed', 'remarks' => 'Checked evidence and verified', 'timestamp' => now()->toIso8601String()]]]);
        $this->actingAs($this->admin)->get('/admin/compliance-records?monitor=1&overdue=1&car='.$car->getKey())->assertOk()
            ->assertSee($car->checkCode)->assertSee('Overdue')->assertSee('In Progress')->assertSee('Verification pending')->assertDontSee($closed->checkCode);
        $this->get('/admin/compliance-records?monitor=1&car='.$closed->getKey())->assertOk()->assertSee('Checked evidence and verified')->assertSee('Verification results: Not recorded');
        $this->get('/admin/compliance-records?monitor=1&car='.$closed->getKey())
            ->assertSee('id="car-history-dialog"', false)->assertSee('data-auto-open="true"', false)->assertSee('data-car-history', false);
        $this->get('/admin/compliance-records?monitor=1&history=1&car='.$closed->getKey())->assertOk()
            ->assertSee('Checked evidence and verified')->assertSee('Permitted linked files')->assertDontSee('<html', false)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->patchJson('/api/v1/compliance-checks/'.$car->getKey().'/status', ['correctiveStatus' => 'closed', 'remarks' => 'ATL override'])->assertForbidden();
        $outside = Department::create(['collegeName' => 'OTHER', 'departmentName' => 'Outside']);
        $foreign = $this->car(['departmentId' => $outside->getKey()]);
        $this->get('/admin/compliance-records?monitor=1&car='.$foreign->getKey())->assertNotFound();
        $this->get('/admin/compliance-records?monitor=1&history=1&car='.$foreign->getKey())->assertNotFound();
        $this->get('/admin/compliance-records?monitor=1&history=1')->assertStatus(422);
        $url = '/api/v1/admin/cars';
        $this->getJson($url.'?overdue=1&status=in_progress')->assertOk()
            ->assertJsonPath('data.total', 1)->assertJsonPath('data.records.0._id', (string) $car->getKey())
            ->assertJsonMissingPath('data.exportRows')->assertJsonStructure(['data' => ['summary', 'departments', 'pages']]);
        $this->getJson($url.'/'.$closed->getKey())->assertOk()->assertJsonFragment(['remarks' => 'Checked evidence and verified'])
            ->assertJsonStructure(['data' => ['official', 'timeline', 'evidence', 'verificationHistory']]);
        $this->getJson($url.'/'.$foreign->getKey())->assertNotFound();
        $this->actingAs($this->auditor)->getJson($url)->assertForbidden();
        $this->getJson($url.'/'.$car->getKey())->assertForbidden();

        $this->assertSame('in_progress', $car->fresh()->correctiveStatus);
    }
}
