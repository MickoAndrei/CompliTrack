<?php

namespace Tests\Feature;

use App\Http\Middleware\SystemAccess;
use App\Models\{ArchiveDocument, User};
use App\Services\AuditPlanExport;
use MongoDB\BSON\ObjectId;
use Tests\TestCase;

class AuditPlanExportTest extends TestCase
{
    public function test_export_snapshot_preserves_exact_identity_without_unlisted_fields(): void
    {
        $doc = new ArchiveDocument();
        $doc->setAttribute('_id', new ObjectId('0123456789abcdef01234567'));
        $doc->versionGroupId = new ObjectId('0123456789abcdef01234568');
        $doc->auditPlan = ['version' => 3, 'status' => 'draft', 'documentVersion' => 2, 'documentChecksum' => 'checksum',
            'header' => ['cycle' => '2027', 'unitIds' => ['unit'],
                'referenceRevisions' => [['documentId' => 'canonical', 'revisionId' => 'revision']],
                'privateField' => 'not exported'],
            'history' => [['remarks' => 'not exported']]];
        $snapshot = app(AuditPlanExport::class)->payload($doc);
        $this->assertSame('0123456789abcdef01234568', $snapshot['document']['canonicalId']);
        $this->assertSame('0123456789abcdef01234567', $snapshot['document']['revisionId']);
        $this->assertSame(3, $snapshot['planVersion']);
        $this->assertSame('checksum', $snapshot['document']['checksum']);
        $this->assertSame(['cycle' => '2027', 'unitIds' => ['unit'],
            'referenceRevisions' => [['documentId' => 'canonical', 'revisionId' => 'revision']]], $snapshot['header']);
        $this->assertStringContainsString('not authorization', $snapshot['notice']);
        $this->assertMatchesRegularExpression('/^sha256:[a-f0-9]{64}$/', $snapshot['snapshotHash']);
        $this->assertArrayNotHasKey('history', $snapshot);
    }

    public function test_other_roles_are_denied_export_before_any_document_lookup(): void
    {
        $this->withoutMiddleware(SystemAccess::class);
        foreach ([0, 2, 3] as $role) {
            $user = new User(['fullName' => 'Test', 'roleId' => $role, 'isActive' => true]);
            $user->setAttribute('_id', new ObjectId());
            $this->actingAs($user)->getJson('/api/v1/audit-plans/0123456789abcdef01234567/export')->assertForbidden();
            $this->get('/api/v1/audit-plans/0123456789abcdef01234567/export/print')->assertForbidden();
        }
    }
}
