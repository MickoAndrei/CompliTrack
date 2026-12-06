<?php
namespace App\Services;

use App\Models\{ArchiveDocument, Audit, College, Department, QmsCategory, User};

/** Presentation and view narrowing; never replaces the authorized base query. */
class QmsBrowser
{
    public function departmentIds(User $actor): array
    {
        $ids = $actor->archiveResponsibility === 'department_head'
            ? (($actor->archiveUnitIds ?? []) ?: [$actor->departmentId]) : [$actor->departmentId];
        return array_values(array_filter(array_unique(array_map('strval', $ids))));
    }

    public function departmentUnits(User $actor)
    {
        $query = app(QmsArchiveAccess::class)->organizationalUnits($actor, true);
        $ids = $this->departmentIds($actor);
        if ($ids !== [] || !app(QmsArchiveAccess::class)->isAuditTeamLeader($actor)) {
            $query->whereIn('_id', app(QmsArchiveAccess::class)->ids($ids));
        }
        return $query;
    }

    public function folderMetadata($folder, User $actor): array
    {
        $owner = $folder instanceof Department ? $folder->departmentName : null;
        $references = app(QmsRequestReferences::class);
        if (!$owner && $folder->departmentId) { $owner = $references->find(Department::class, $folder->departmentId)?->departmentName; }
        if (!$owner && $folder->createdByUserId) { $owner = $references->find(User::class, $folder->createdByUserId)?->fullName; }
        if (!$owner && $folder->collegeId) { $owner = $references->find(College::class, $folder->collegeId)?->collegeName; }
        return ['ownerName' => $owner, 'createdAt' => $folder->createdAt?->toIso8601String(),
            'updatedAt' => $folder->updatedAt?->toIso8601String(),
            'auditStatus' => $folder->auditAssignmentId ? $references->find(Audit::class, $folder->auditAssignmentId)?->status : null,
            'isStarred' => in_array((string) $folder->getKey(), array_map('strval', $actor->qmsStarredFolderIds ?? []), true)];
    }

    public function auditFolderIds(array $folders): array
    {
        $ids = array_column(array_filter($folders, fn ($f) => !empty($f['auditRelated']) || in_array($f['folderPolicy'], ['administration', 'evidence', 'notes'], true) || !empty($f['auditAssignmentId'])), '_id');
        do {
            $before = count($ids);
            foreach ($folders as $folder) {
                if (in_array($folder['parentId'], $ids, true) && !in_array($folder['_id'], $ids, true)) { $ids[] = $folder['_id']; }
            }
        } while ($before !== count($ids));
        return $ids;
    }

    public function isAuditFolder(QmsCategory $folder): bool
    {
        $seen = [];
        while ($folder && !in_array((string) $folder->getKey(), $seen, true) && count($seen) < 12) {
            if (in_array($folder->folderPolicy, ['administration', 'evidence', 'notes'], true) || $folder->auditAssignmentId) { return true; }
            $seen[] = (string) $folder->getKey();
            $folder = $folder->parentId ? app(QmsRequestReferences::class)->find(QmsCategory::class, $folder->parentId) : null;
        }
        return false;
    }

    public function assignments(User $actor)
    {
        if (!$actor->isActive || !in_array((int) $actor->roleId, [1, 2], true)) { return collect(); }
        $scope = app(OrganizationScope::class);
        $units = (int) $actor->roleId === 1 ? $scope->administrativeIds($actor) : app(QmsRepositoryPolicy::class)->auditorUnitIds($actor);
        return Audit::whereIn('departmentId', $scope->values($units))
            ->whereIn('auditorId', $scope->values([$actor->getKey()]))
            ->whereNotIn('status', ['cancelled', 'revoked'])->get()->values();
    }

    /** Auditor shortcuts are based on the ATL's current administrative units and existing assignments. */
    public function auditorWorkspaces(User $actor): array
    {
        $policy = app(QmsRepositoryPolicy::class);
        if (!$policy->leader($actor)) { return []; }
        $scope = app(OrganizationScope::class);
        $assignments = Audit::whereIn('departmentId', $scope->values($scope->administrativeIds($actor)))
            ->whereNotIn('status', ['cancelled', 'revoked'])->get(['_id', 'auditorId']);
        $ids = $assignments->pluck('auditorId')->filter()->map('strval')->unique()->values()->all();
        $cluster = $actor->archiveCluster;
        $people = User::where('roleId', 2)->where('isActive', true)->where(function ($query) use ($scope, $ids, $cluster) {
            $query->whereIn('_id', $scope->values($ids));
            if ($cluster && app(IqaClusterRegistry::class)->cluster($cluster)?->isActive) { $query->orWhere('archiveCluster', $cluster); }
        })->get(['fullName', 'archiveCluster']);
        return $people->map(fn ($person) => [
            '_id' => (string) $person->getKey(), 'name' => $person->fullName ?: 'Auditor',
            'assignmentIds' => $assignments->filter(fn ($audit) => (string) $audit->auditorId === (string) $person->getKey())
                ->map(fn ($audit) => (string) $audit->getKey())->values()->all(),
        ])->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
    }

    public function latest($query)
    {
        // Deduplicate by the recorded identity, never by title. An evidence-only user may
        // see a historical revision without gaining access to the newer private revision.
        $latest = (clone $query)->orderBy('versionNumber', 'desc')->orderBy('createdAt', 'desc')->orderBy('_id', 'desc')
            ->get(['_id', 'versionGroupId', 'versionNumber', 'createdAt'])->unique(fn ($doc) => (string) ($doc->versionGroupId ?: $doc->getKey()));
        return $query->whereIn('_id', $latest->map(fn ($doc) => $doc->getKey())->all());
    }

    /** Built-in categories are hidden in workspace browsing, so their records stay at the nearest visible folder. */
    public function workspaceCategoryIds(Department $unit, ?string $parentId): array
    {
        if ($parentId && app(QmsRequestReferences::class)->find(QmsCategory::class, $parentId)?->folderPolicy) {
            return [];
        }
        $collegeIds = app(QmsArchiveAccess::class)->ids([$unit->collegeId]);
        $categories = QmsCategory::whereIn('collegeId', array_merge($collegeIds, [(string) $unit->collegeId]))
            ->where('unitType', $unit->unitType)->where('isActive', true)->get(['_id', 'parentId', 'departmentId', 'userManaged', 'folderPolicy']);
        $children = [];
        foreach ($categories as $category) {
            if ($category->userManaged || $category->folderPolicy
                || ($category->departmentId && (string) $category->departmentId !== (string) $unit->getKey())) {
                continue;
            }
            $children[(string) $category->parentId][] = (string) $category->getKey();
        }
        $ids = []; $pending = [(string) $parentId]; $seen = [(string) $parentId => true];
        while ($pending !== []) {
            $parent = array_pop($pending);
            foreach ($children[$parent] ?? [] as $id) {
                if (isset($seen[$id])) { continue; }
                $seen[$id] = true; $ids[] = $id; $pending[] = $id;
            }
        }
        return $ids;
    }

    public function starredGroups(User $actor): array
    {
        $saved = app(QmsArchiveAccess::class)->ids($actor->qmsStarredIds ?? []);
        return ArchiveDocument::whereIn('_id', $saved)->get(['_id', 'versionGroupId'])
            ->map(fn ($doc) => (string) ($doc->versionGroupId ?: $doc->getKey()))->unique()->values()->all();
    }

    public function folder(User $actor, string $id, ?string $unitId = null): array
    {
        $folder = QmsCategory::where('_id', \App\Support\MongoId::parse($id))->where('isActive', true)->firstOrFail();
        $unit = $folder->departmentId ? Department::find($folder->departmentId) : ($unitId ? Department::find(\App\Support\MongoId::parse($unitId)) : null);
        $permissions = $folder->folderPolicy ? app(QmsRepositoryPolicy::class)->permissions($actor, $folder)
            : ($unit ? app(QmsFolderAccess::class)->permissions($actor, $unit, $folder) : []);
        abort_unless($permissions['view'] ?? false, 404);
        return [$folder, $unit, $permissions];
    }
}
