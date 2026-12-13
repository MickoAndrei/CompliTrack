<?php
namespace App\Services;

use App\Models\{ArchiveDocument, Audit, ComplianceCheck, Department, User};
use MongoDB\BSON\ObjectId;

class QmsArchiveAccess
{
    public function isAuditTeamLeader(User $actor): bool
    {
        if (!$actor->isActive || (int) $actor->roleId !== 1) { return false; }
        $key = 'qms.auditTeamLeader.'.(string) $actor->getKey();
        $attributes = request()->attributes;
        if (!$attributes->has($key)) {
            $units = $this->ids(app(QmsRepositoryPolicy::class)->units()->get(['_id'])->map(fn ($unit) => $unit->getKey())->all());
            $attributes->set($key, Audit::whereIn('reviewerId', [new ObjectId((string) $actor->getKey()), (string) $actor->getKey()])
                ->whereIn('departmentId', array_merge($units, array_map('strval', $units)))->exists());
        }
        return $attributes->get($key);
    }

    public function ids(array $ids): array
    {
        return array_values(array_map(fn ($id) => new ObjectId($id), array_unique(array_filter(array_map('strval', $ids), fn ($id) => preg_match('/^[a-f0-9]{24}$/i', $id)))));
    }

    public function organizationalUnits(User $actor, bool $verifiedOnly = false)
    {
        $query = app(OrganizationScope::class)->units();
        if ($verifiedOnly && config('organization.institutionalGovernanceEnabled')) { $query->where('ownershipVerified', true); }
        if (!$actor->isActive) { return $query->whereRaw(['_id' => null]); }
        if ($actor->archiveResponsibility === 'cluster_administrator') { return app(QmsFolderAccess::class)->units($actor); }
        if ((int) $actor->roleId === 1) { return $query->whereIn('_id', app(OrganizationScope::class)->values(array_merge(app(OrganizationScope::class)->administrativeIds($actor), app(OrganizationScope::class)->membershipIds($actor)))); }
        if ((int) $actor->roleId === 0) { return $query; }
        if ((int) $actor->roleId === 2) {
            return $query->whereIn('_id', $this->ids(array_merge(app(QmsRepositoryPolicy::class)->auditorUnitIds($actor), app(OrganizationScope::class)->membershipIds($actor))));
        }
        if (in_array($actor->archiveResponsibility, ['college_dean', 'college_secretary', 'cluster_administrator'], true)) {
            $colleges = \App\Models\College::whereIn('_id', $this->ids($actor->archiveCollegeIds ?? []))->where('isActive', true)->get(['_id'])->map(fn ($college) => $college->getKey())->all();
            return $query->whereIn('collegeId', $this->ids($colleges));
        }
        $explicitUnits = $actor->archiveUnitIds ?? [];
        $unitIds = in_array($actor->archiveResponsibility, ['department_head'], true) && $explicitUnits !== []
            ? $explicitUnits : array_merge([$actor->departmentId], $explicitUnits);
        return $query->whereIn('_id', $this->ids($unitIds));
    }

    public function documents(User $actor, bool $download = false)
    {
        $query = ArchiveDocument::whereNull('deletedAt');
        if (!$actor->isActive || !in_array((int) $actor->roleId, [1, 2, 3], true)) { return $query->whereRaw(['_id' => null]); }
        $scope = app(OrganizationScope::class);
        $enabled = $scope->values($scope->units()->get(['_id'])->modelKeys());
        $members = $scope->values($scope->membershipIds($actor));
        $administration = $scope->values($scope->administrativeIds($actor));
        $actorIds = [new ObjectId((string) $actor->getKey()), (string) $actor->getKey()];
        $noteFolders = (int) $actor->roleId === 2 ? \App\Models\QmsCategory::where('folderPolicy', 'notes')->get() : collect();
        $branches = app(QmsRepositoryPolicy::class)->baseDocumentBranches($actorIds, $members, $administration);
        $archiveIds = []; $auditIds = [];
        if ((int) $actor->roleId === 2) {
            [$archiveIds, $auditIds] = $this->auditEvidence($actor);
            $branches[] = ['_id' => ['$in' => $archiveIds]];
            $branches[] = ['sharedAuditIds' => ['$in' => $scope->values($auditIds)]];
            $notes = $noteFolders
                ->filter(fn ($f) => app(QmsRepositoryPolicy::class)->permissions($actor, $f)['view'])->modelKeys();
            $branches[] = ['categoryId' => ['$in' => $scope->values($notes)]];
        }
        if ((int) $actor->roleId === 1) {
            $reviews = Audit::whereIn('reviewerId', $actorIds)->whereIn('departmentId', $enabled)->where('status', '!=', 'cancelled')->get(['_id'])->modelKeys();
            $auditIds = array_merge($auditIds, $reviews);
            $branches[] = ['sharedAuditIds' => ['$in' => $scope->values($reviews)]];
        }
        $conditions = [['departmentId' => ['$in' => $enabled]], ['ownershipVerified' => true], ['$or' => $branches]];
        if ($download) {
            $conditions[] = ['$or' => [['downloadAllowed' => ['$ne' => false]], ['departmentId' => ['$in' => $administration]]]];
            $conditions[] = ['$or' => [['recordType' => 'file'], ['recordType' => ['$exists' => false]]]];
        }
        $hidden = app(QmsFolderAccess::class)->hiddenIds($actor);
        if ($hidden !== []) {
            // Hidden folders may be reached only through an independently authorized audit or administration scope.
            $conditions[] = ['$or' => [
                ['categoryId' => ['$nin' => $scope->values($hidden)]],
                ['_id' => ['$in' => $scope->values($archiveIds)]],
                ['sharedAuditIds' => ['$in' => $scope->values($auditIds)]],
                ['departmentId' => ['$in' => $administration]],
            ]];
        }
        return $query->whereRaw(['$and' => $conditions]);
    }

    // Summary queries must not broaden the caller's document visibility.
    public function summaryDocuments(User $actor)
    {
        return $this->documents($actor);
    }

    private function auditEvidence(User $actor): array
    {
        $departments = $this->ids(app(QmsRepositoryPolicy::class)->auditorUnitIds($actor));
        $departments = array_merge($departments, array_map('strval', $departments));
        $actorIds = [new ObjectId((string) $actor->getKey()), (string) $actor->getKey()];
        $audits = Audit::whereIn('auditorId', $actorIds)->whereIn('departmentId', $departments)->whereNotIn('status', ['cancelled', 'revoked'])->get(['auditorId', 'departmentId', 'status', 'items', 'evidenceRequests', 'planId', 'planArchiveIds', 'referenceRevisions', 'planAuthorizationSnapshot.referenceRevisions'])
            ->filter(fn ($audit) => app(QmsRepositoryPolicy::class)->assigned($actor, $audit));
        $currentIds = $this->ids($audits->map(fn ($audit) => $audit->getKey())->all());
        $archives = ComplianceCheck::whereIn('auditorId', $actorIds)->whereIn('departmentId', $departments)
            ->whereIn('sourceAuditId', array_merge($currentIds, array_map('strval', $currentIds)))
            ->get(['linkedArchiveIds'])->flatMap(fn ($check) => $check->linkedArchiveIds ?? [])->all();
        foreach ($audits as $audit) {
            foreach ($audit->items ?? [] as $item) {
                foreach ($item['evidence'] ?? [] as $evidence) { if (!empty($evidence['archiveId'])) { $archives[] = $evidence['archiveId']; } }
            }
            foreach ($audit->evidenceRequests ?? [] as $request) {
                // Drafts are not shared evidence; only submitted responses are available to the assigned auditor.
                foreach ($request['responses'] ?? [] as $response) { if (!empty($response['archiveId'])) { $archives[] = $response['archiveId']; } }
            }
        }
        $dpms = app(AuditPlanReference::class)->assignedDpms($audits)->flatten(1)->pluck('id')->all();
        return [$this->ids(array_merge($archives, $dpms)), $this->ids($audits->map(fn ($audit) => $audit->getKey())->all())];
    }

    public function referencedEvidenceIds(User $actor, ?string $auditId = null): array
    {
        $units = $this->organizationalUnits($actor, true)->get(['_id'])->map(fn ($unit) => $unit->getKey())->all();
        $audits = Audit::whereIn('departmentId', array_merge($this->ids($units), array_map('strval', $units)));
        if ($auditId) { $audits->where('_id', new ObjectId($auditId)); }
        if ((int) $actor->roleId === 2) {
            $audits->whereIn('auditorId', [new ObjectId((string) $actor->getKey()), (string) $actor->getKey()]);
            $audits->whereIn('departmentId', app(OrganizationScope::class)->values(app(QmsRepositoryPolicy::class)->auditorUnitIds($actor)))
                ->whereNotIn('status', ['cancelled', 'revoked']);
        }
        $ids = [];
        foreach ($audits->get(['auditorId', 'departmentId', 'status', 'items', 'evidenceRequests']) as $audit) {
            if ((int) $actor->roleId === 2 && !app(QmsRepositoryPolicy::class)->assigned($actor, $audit)) { continue; }
            foreach ($audit->items ?? [] as $item) {
                foreach ($item['evidence'] ?? [] as $evidence) { if (!empty($evidence['archiveId'])) { $ids[] = $evidence['archiveId']; } }
            }
            foreach ($audit->evidenceRequests ?? [] as $request) {
                foreach ($request['responses'] ?? [] as $response) { if (!empty($response['archiveId'])) { $ids[] = $response['archiveId']; } }
            }
        }
        return $this->ids($ids);
    }

    public function canCreate(User $actor, Department $unit): bool
    {
        return app(QmsFolderAccess::class)->permissions($actor, $unit)['upload'];
    }

    public function canManage(User $actor, ArchiveDocument $document, bool $visibleChecked = false): bool
    {
        if (!$actor->isActive || !in_array((int) $actor->roleId, [1, 2, 3], true)) { return false; }
        if (!$visibleChecked && !$this->documents($actor)->where('_id', $document->getKey())->exists()) { return false; }
        if ((int) $actor->roleId === 1 && app(OrganizationScope::class)->manages($actor, $document->departmentId)) { return true; }
        $unit = app(QmsRequestReferences::class)->find(Department::class, $document->departmentId);
        $folder = $document->categoryId ? app(QmsRequestReferences::class)->find(\App\Models\QmsCategory::class, $document->categoryId) : null;
        return $unit && (in_array($actor->archiveResponsibility, ['department_head', 'college_secretary', 'college_dean', 'cluster_administrator'], true) || $folder?->folderPolicy === 'notes')
            && app(QmsFolderAccess::class)->permissions($actor, $unit, $folder)['upload'];
    }
}
