<?php
namespace App\Services;

use App\Models\{Audit, College, Department, QmsCategory, User};

/** Access to manually organized folders. Labels never participate in authorization. */
class QmsRepositoryPolicy
{
    public const POLICIES = ['department', 'evidence', 'notes', 'administration'];

    public function college(): ?College
    {
        $attributes = request()->attributes;
        if (!$attributes->has('qms.repository.college')) {
            $id = request()->input('collegeId');
            $query = app(OrganizationScope::class)->colleges();
            if ($id && preg_match('/^[a-f0-9]{24}$/i', $id)) { $query->where('_id', \App\Support\MongoId::parse($id)); }
            $attributes->set('qms.repository.college', $query->orderBy('_id')->first());
        }
        return $attributes->get('qms.repository.college');
    }

    public function units()
    {
        return app(OrganizationScope::class)->units();
    }

    public function leader(User $actor): bool
    {
        if (!$actor->isActive || (int) $actor->roleId !== 1) { return false; }
        return app(AuditPlanPermissions::class)->canPrepare($actor, app(OrganizationScope::class)->administrativeIds($actor));
    }

    public function unit(string $id): ?Department
    {
        $key = 'qms.repository.units';
        if (!request()->attributes->has($key)) {
            request()->attributes->set($key, $this->units()->get()->keyBy(fn ($unit) => (string) $unit->getKey()));
        }
        return request()->attributes->get($key)->get($id);
    }

    public function departmentMember(User $actor, string $unitId): bool
    {
        if (!$actor->isActive || (int) $actor->roleId === 0) { return false; }
        $ids = $actor->archiveResponsibility === 'department_head'
            ? (($actor->archiveUnitIds ?? []) ?: [$actor->departmentId]) : [$actor->departmentId];
        return in_array($unitId, array_map('strval', $ids), true)
            && ((int) $actor->roleId === 3 || $actor->archiveResponsibility === 'department_head');
    }

    public function assignment(User $actor, ?string $id): ?Audit
    {
        if (!$id || !preg_match('/^[a-f0-9]{24}$/i', $id)) { return null; }
        $audit = app(QmsRequestReferences::class)->find(Audit::class, $id);
        if (!$audit || !$this->unit((string) $audit->departmentId)
            || in_array($audit->status, ['cancelled'], true)) { return null; }
        return $audit;
    }

    public function assigned(User $actor, Audit $audit): bool
    {
        return $this->auditorEligibleForUnit($actor, (string) $audit->departmentId)
            && (string) $audit->auditorId === (string) $actor->getKey()
            && !in_array((string) $audit->status, ['cancelled', 'revoked'], true);
    }

    /** Eligibility does not grant access; an audit assignment is required for that. */
    public function auditorEligibleForUnit(User $actor, string $unitId): bool
    {
        return (bool) $actor->isActive && (int) $actor->roleId === 2 && $unitId !== '';
    }

    /** Auditor-side authority only; independent auditee grants are evaluated separately. */
    public function auditorUnitAllowed(User $actor, string $unitId): bool
    {
        return $this->auditorEligibleForUnit($actor, $unitId)
            && in_array($unitId, $this->auditorUnitIds($actor), true);
    }

    public function auditorUnitIds(User $actor): array
    {
        if (!$actor->isActive || (int) $actor->roleId !== 2 || !$actor->getKey()) { return []; }
        $ids = Audit::whereIn('auditorId', app(OrganizationScope::class)->values([$actor->getKey()]))
            ->whereNotIn('status', ['cancelled', 'revoked'])->pluck('departmentId')->map('strval')->unique()->all();
        return array_values(array_filter($ids, fn ($id) => $this->auditorEligibleForUnit($actor, $id)));
    }

    /** Legacy accessUserIds are intentionally absent: their authority and capacity are unknown. */
    public function baseDocumentBranches(array $actorIds, array $memberIds, array $administrativeIds): array
    {
        return [
            ['$and' => [['departmentId' => ['$in' => $memberIds]], ['documentClass' => ['$ne' => 'audit_working_document']], ['$or' => [
                ['uploadedByUserId' => ['$in' => $actorIds]], ['visibility' => ['$in' => ['department', 'college']]],
            ]]]],
            ['departmentId' => ['$in' => $administrativeIds]],
        ];
    }

    public function permissions(User $actor, QmsCategory $folder): array
    {
        $attributes = request()->attributes;
        if (!$attributes->get('qms.cacheScopes', false)) { return $this->resolvePermissions($actor, $folder); }
        $key = 'qms.repository.permissions.'.(string) $actor->getKey().'.'.(string) $folder->getKey();
        if (!$attributes->has($key)) { $attributes->set($key, $this->resolvePermissions($actor, $folder)); }
        return $attributes->get($key);
    }

    private function resolvePermissions(User $actor, QmsCategory $folder): array
    {
        $permissions = array_fill_keys(QmsFolderAccess::ACTIONS, false);
        if (!$actor->isActive || !$folder->isActive || !$this->eligibleCollege((string) $folder->collegeId)) { return $permissions; }
        $unit = $folder->departmentId ? $this->unit((string) $folder->departmentId) : null;
        if ($folder->departmentId && (!$unit || (string) $unit->collegeId !== (string) $folder->collegeId)) { return $permissions; }
        if ($this->leader($actor) && $folder->departmentId && app(OrganizationScope::class)->manages($actor, $folder->departmentId)) { return array_fill_keys(QmsFolderAccess::ACTIONS, true); }
        if ($this->leader($actor) && !$folder->departmentId) {
            if (app(OrganizationScope::class)->managesCollege($actor, $folder->collegeId)) { return array_fill_keys(QmsFolderAccess::ACTIONS, true); }
        }
        if (!$unit) { return $permissions; }
        $member = $this->departmentMember($actor, (string) $unit->getKey());
        $manager = $member && $actor->archiveResponsibility === 'department_head';
        if ($folder->folderPolicy === 'department') {
            $permissions['view'] = $member;
            foreach (QmsFolderAccess::ACTIONS as $action) { if ($action !== 'view') { $permissions[$action] = $manager; } }
            // Explicit grants may authorize uploads by department auditees.
            $grant = collect($actor->qmsFolderGrants ?? [])->first(fn ($g) => (string) ($g['unitId'] ?? '') === (string) $unit->getKey());
            if ($grant) { foreach ($permissions as $action => $allowed) { $permissions[$action] = $member && in_array($action, $grant['actions'] ?? [], true); } }
        } elseif (in_array($folder->folderPolicy, ['evidence', 'notes'], true)) {
            $audit = $this->assignment($actor, (string) $folder->auditAssignmentId);
            if (!$audit || (string) $audit->departmentId !== (string) $folder->departmentId
                || (string) $audit->auditorId !== (string) $folder->auditorId) { return $permissions; }
            $assigned = $this->assigned($actor, $audit);
            if ($folder->folderPolicy === 'notes') {
                return array_fill_keys(QmsFolderAccess::ACTIONS, $assigned);
            }
            $permissions['view'] = $member || $assigned;
            foreach (['create', 'rename', 'move', 'delete', 'manage', 'upload'] as $action) { $permissions[$action] = $manager; }
            $grant = collect($actor->qmsFolderGrants ?? [])->first(fn ($g) => (string) ($g['unitId'] ?? '') === (string) $unit->getKey());
            if ($member && $grant) { $permissions['upload'] = in_array('upload', $grant['actions'] ?? [], true) && in_array('view', $grant['actions'] ?? [], true); }
        }
        return $permissions;
    }

    private function eligibleCollege(string $id): bool
    {
        $scope = app(OrganizationScope::class);
        $attributes = request()->attributes;
        if (!$attributes->get('qms.cacheScopes', false)) { return $scope->colleges()->where('_id', $id)->exists(); }
        $key = 'qms.repository.colleges';
        if (!$attributes->has($key)) { $attributes->set($key, array_map('strval', $scope->eligibleColleges()->modelKeys())); }
        return in_array($id, $attributes->get($key), true);
    }

    public function options(User $actor): array
    {
        $leader = $this->leader($actor);
        $units = $this->units()->get()->filter(fn ($unit) => ($leader && app(OrganizationScope::class)->manages($actor, $unit->getKey())) || ($this->departmentMember($actor, (string) $unit->getKey()) && $actor->archiveResponsibility === 'department_head'));
        $audits = Audit::whereIn('departmentId', app(QmsArchiveAccess::class)->ids($this->units()->get(['_id'])->map(fn ($unit) => $unit->getKey())->all()))->where('status', '!=', 'cancelled')->get()
            ->filter(fn ($audit) => $this->assigned($actor, $audit) || $units->contains(fn ($u) => (string) $u->getKey() === (string) $audit->departmentId));
        $colleges = app(OrganizationScope::class)->colleges()->get()->filter(fn ($c) => $leader && app(OrganizationScope::class)->managesCollege($actor, $c->getKey()));
        return ['leader' => $leader, 'colleges' => $colleges->map(fn ($c) => ['_id' => (string) $c->getKey(), 'name' => $c->collegeName])->values()->all(),
            'units' => $units->map(fn ($u) => ['_id' => (string) $u->getKey(), 'name' => $u->departmentName])->values()->all(),
            'assignments' => $audits->map(fn ($a) => ['_id' => (string) $a->getKey(), 'name' => $a->title ?: $a->auditCode ?: 'Audit assignment',
                'unitId' => (string) $a->departmentId, 'auditorId' => (string) $a->auditorId, 'canNotes' => $leader || $this->assigned($actor, $a)])->values()->all()];
    }

    public function navigation(User $actor): array
    {
        if ((int) $actor->roleId === 0) {
            return [];
        }
        // Virtual roots expose authorized descendants without returning confidential ancestors or siblings.
        $all = QmsCategory::whereNotNull('folderPolicy')->where('isActive', true)->get();
        app(QmsRequestReferences::class)->remember($all);
        app(QmsRequestReferences::class)->prime(Audit::class, $all->pluck('auditAssignmentId')->all());
        $folders = $all->filter(fn ($folder) => $this->permissions($actor, $folder)['view']);
        $authorized = $folders->map(fn ($folder) => (string) $folder->getKey())->all();
        // Cycle ancestors are navigation paths only; siblings and their files remain private.
        foreach ($folders->values() as $folder) {
            $seen = [];
            while ($folder->parentId && !in_array((string) $folder->parentId, $seen, true)) {
                $seen[] = (string) $folder->parentId;
                $parent = $all->first(fn ($candidate) => (string) $candidate->getKey() === (string) $folder->parentId);
                if (!$parent || !$parent->cycleKey || (string) $parent->collegeId !== (string) $folder->collegeId) { break; }
                if (!$folders->contains(fn ($candidate) => (string) $candidate->getKey() === (string) $parent->getKey())) { $folders->push($parent); }
                $folder = $parent;
            }
        }
        if ($actor->isActive && in_array((int) $actor->roleId, [1, 2, 3], true)) {
            $visibleColleges = app(OrganizationScope::class)->units()->whereIn('_id', app(OrganizationScope::class)->values(array_merge(app(OrganizationScope::class)->membershipIds($actor), app(OrganizationScope::class)->administrativeIds($actor), $this->auditorUnitIds($actor))))->pluck('collegeId')->map('strval')->all();
            foreach ($all->filter(fn ($folder) => $folder->cycleRoot && in_array((string) $folder->collegeId, $visibleColleges, true)) as $root) {
                if (!$folders->contains(fn ($folder) => (string) $folder->getKey() === (string) $root->getKey())) { $folders->push($root); }
            }
        }
        $visible = $folders->map(fn ($f) => (string) $f->getKey())->all();
        $navigation = $folders->map(fn ($f) => ['_id' => (string) $f->getKey(), 'name' => $f->name, 'folderPolicy' => $f->folderPolicy,
            'parentId' => in_array((string) $f->parentId, $visible, true) ? (string) $f->parentId : null,
            'virtualRoot' => $f->parentId && !in_array((string) $f->parentId, $visible, true),
            'collegeId' => (string) $f->collegeId, 'departmentId' => $f->departmentId ? (string) $f->departmentId : null,
            'auditAssignmentId' => $f->auditAssignmentId ? (string) $f->auditAssignmentId : null,
            'auditRelated' => app(QmsBrowser::class)->isAuditFolder($f),
            'cycleRoot' => (bool) $f->cycleRoot, 'currentCycle' => (bool) $f->cycleRoot && $f->cycleKey === config('qms.currentAuditCycle'),
            'workspaceArea' => (bool) $f->workspaceArea, 'workspaceRoot' => (bool) $f->workspaceRoot,
            'auditorId' => $f->auditorId ? (string) $f->auditorId : null,
            'navigationOnly' => !in_array((string) $f->getKey(), $authorized, true),
            'permissions' => in_array((string) $f->getKey(), $authorized, true) ? $this->permissions($actor, $f) : ['view' => true],
            ...app(QmsBrowser::class)->folderMetadata($f, $actor)])->values()->all();
        $auditIds = app(QmsBrowser::class)->auditFolderIds($navigation);
        return array_map(fn ($folder) => [...$folder, 'auditRelated' => in_array($folder['_id'], $auditIds, true)], $navigation);
    }
}
