<?php

namespace App\Services;

use App\Models\ArchiveDocument;

/** A preparation snapshot, never a grant or approval record. */
class AuditPlanExport
{
    public function payload(ArchiveDocument $document): array
    {
        $plan = $document->auditPlan ?? [];
        if ($plan instanceof \Traversable) { $plan = iterator_to_array($plan); }
        if (!is_array($plan)) { $plan = []; }
        $identity = app(QmsDocumentIdentity::class);
        $allowed = array_flip(['preparationSchema', 'iqaNumber', 'auditType', 'cycle', 'objectives', 'objectiveItems', 'campusId', 'campusIds',
            'organizationGroupIds', 'selectAllUnits', 'unitIds', 'reviewerIds', 'teamMembers', 'teamMemberIds', 'secretaryId', 'dailySecretaries',
            'scheduleEntries', 'assignments', 'referenceRevisionIds', 'referenceRevisions', 'scope', 'scopeItems',
            'criteria', 'applicableProcesses', 'scheduleStart', 'scheduleEnd', 'procedureReference']);
        $header = $plan['header'] ?? [];
        if ($header instanceof \Traversable) { $header = iterator_to_array($header); }
        $sessionSchema = !empty($header['scheduleEntries']) || ($header['preparationSchema'] ?? 1) >= 2;
        if (!$sessionSchema) {
            // Preserve hashes of already submitted legacy preparation snapshots.
            $allowed = array_flip(['cycle', 'objectives', 'campusId', 'unitIds', 'reviewerIds', 'assignments',
                'referenceRevisions', 'scope', 'criteria', 'scheduleStart', 'scheduleEnd', 'procedureReference']);
        }
        $snapshot = [
            'format' => $sessionSchema ? 'complitrack-audit-plan-preparation-v2' : 'complitrack-audit-plan-preparation-v1',
            'notice' => 'Preparation snapshot only. This is not authorization, approval or publication.',
            'planVersion' => (int) ($plan['version'] ?? 0),
            'planState' => $plan['status'] ?? 'unknown',
            'document' => [
                'canonicalId' => $identity->documentId($document),
                'revisionId' => $identity->revisionId($document),
                'revisionNumber' => $plan['documentVersion'] ?? null,
                'checksum' => $plan['documentChecksum'] ?? null,
            ],
            'header' => array_intersect_key(is_array($header) ? $header : [], $allowed),
        ];
        if (array_key_exists('supportingAttachment', $header)) {
            $snapshot['header']['supportingAttachment'] = $header['supportingAttachment'];
        }
        $snapshot['snapshotHash'] = 'sha256:'.hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        return $snapshot;
    }
}
