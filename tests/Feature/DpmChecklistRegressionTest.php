<?php

namespace Tests\Feature;

use App\Models\{Audit, Department, User};
use Illuminate\Support\Facades\DB;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class DpmChecklistRegressionTest extends TestCase
{
    private ?string $database = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (getenv('RUN_MONGODB_AUDIT_TESTS') !== '1') {
            $this->markTestSkipped('Requires isolated MongoDB.');
        }
        $this->database = 'ct_dpm_test_'.bin2hex(random_bytes(6));
        config(['database.connections.mongodb.database' => $this->database]);
        DB::purge('mongodb');
        $this->assertSame($this->database, DB::connection('mongodb')->getMongoDB()->getDatabaseName());
        $this->withoutVite();
    }

    protected function tearDown(): void
    {
        if ($this->database) {
            $db = DB::connection('mongodb')->getMongoDB();
            if ($db->getDatabaseName() === $this->database && str_starts_with($this->database, 'ct_dpm_test_')) {
                $db->drop();
            }
            DB::purge('mongodb');
        }
        parent::tearDown();
    }

    public function test_groups_and_requests_enforce_membership_and_preserve_legacy_items(): void
    {
        $department = Department::create(['departmentName' => 'Synthetic unit', 'collegeName' => 'CET', 'ownershipVerified' => true, 'isActive' => true]);
        $unit = new ObjectId((string) $department->getKey());
        $auditor = User::create(['fullName' => 'Synthetic auditor', 'roleId' => 2, 'isActive' => true, 'departmentId' => $unit, 'assignedDepartmentIds' => [$unit]]);
        $first = User::create(['fullName' => 'First auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => $unit]);
        $second = User::create(['fullName' => 'Second auditee', 'roleId' => 3, 'isActive' => true, 'departmentId' => $unit]);
        $audit = Audit::create(['auditCode' => 'DPM-TEST', 'title' => 'Synthetic audit', 'departmentId' => $unit, 'departmentName' => 'Synthetic unit', 'auditorId' => $auditor->getKey(), 'status' => 'draft', 'version' => 1, 'items' => [['id' => (string) \Illuminate\Support\Str::uuid(), 'question' => 'Legacy question', 'result' => null, 'evidence' => []]]]);
        $this->actingAs($auditor);
        $url = '/audits/'.$audit->getKey();
        $save = fn (array $data) => $this->postJson($url, ['version' => $audit->fresh()->version] + $data);
        foreach ([['A', $first], ['B', $second]] as [$code, $person]) {
            $save(['action' => 'create_checklist', 'documentCode' => $code, 'documentTitle' => 'Document '.$code, 'auditeeIds' => [(string) $person->getKey()]])->assertOk();
        }
        $groups = $audit->fresh()->checklists;
        $this->assertNotSame($groups[0]['id'], $groups[1]['id']);
        $save(['action' => 'add', 'checklistId' => $groups[0]['id'], 'auditeeId' => (string) $second->getKey(), 'question' => 'Wrong recipient'])->assertForbidden();
        foreach ([[$groups[0], $first], [$groups[1], $second]] as [$group, $person]) {
            $save(['action' => 'add', 'checklistId' => $group['id'], 'auditeeId' => (string) $person->getKey(), 'question' => 'Question '.$group['documentCode']])->assertOk();
        }
        $items = $audit->fresh()->items;
        $this->assertArrayNotHasKey('checklistId', $items[0]);
        $this->assertNotSame($items[1]['id'], $items[2]['id']);
        $this->assertSame($groups[0]['id'], $items[1]['checklistId']);
        $request = ['version' => $audit->fresh()->version, 'itemId' => $items[1]['id'], 'auditeeId' => (string) $second->getKey(), 'description' => 'Synthetic evidence', 'referenceStandard' => 'ISO9001-9.2'];
        $this->postJson($url.'/requests', $request)->assertForbidden();
        $request['auditeeId'] = (string) $first->getKey();
        $this->post($url.'/requests', $request)->assertRedirect()->assertSessionHasNoErrors();
        $entry = $audit->fresh()->evidenceRequests[0];
        $this->assertSame($groups[0]['id'], $entry['checklistId']);
        $this->postJson($url, ['version' => 1, 'action' => 'ready'])->assertConflict();
        $response = $this->get($url)->assertOk()->assertSee('Legacy checklist items')->assertSee('Document A')->assertSee('Document B')
            ->assertSee('Checklist created')->assertSee('Evidence requested')->assertSee('Synthetic evidence')
            ->assertDontSee('@foreach', false)->assertDontSee('@php', false);
        if (getenv('WRITE_DPM_UI_FIXTURE') === '1') {
            $dir = storage_path('framework/testing/dpm-regression');
            \Illuminate\Support\Facades\File::ensureDirectoryExists($dir);
            file_put_contents($dir.'/draft.html', $response->getContent());
        }
        $reviewer = User::create(['fullName' => 'Synthetic reviewer', 'roleId' => 1, 'isActive' => true, 'departmentId' => $unit]);
        $audit->fresh()->update(['reviewerId' => $reviewer->getKey(), 'status' => 'submitted']);
        $this->actingAs($reviewer)->get($url.'?review=1')->assertOk()
            ->assertSee('Document A')->assertSee('Document B')->assertSee('Legacy checklist items')
            ->assertSee('Synthetic evidence')->assertDontSee('@foreach', false)->assertDontSee('@php', false);
        $audit->fresh()->update(['status' => 'accepted']);
        $this->actingAs($auditor)->get($url)->assertOk()->assertSee('This workspace is read-only.')
            ->assertDontSee('@elseThis', false)->assertDontSee('@php', false);
    }
}
