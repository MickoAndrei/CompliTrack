<?php
namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{ArchiveDocument, Audit, AuditLog, College, Department, QmsCategory, User};
use App\Services\{AuditLogService, QmsArchiveAccess, QmsArchivePresenter};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class QmsArchiveController extends Controller
{
    public function __construct(private QmsArchiveAccess $access, private QmsArchivePresenter $presenter, private AuditLogService $logs) {}

    public function auditFolders(Request $request)
    {
        abort_if((int) $request->user()->roleId === 0, 403);
        $path = $request->validate(array_fill_keys(\App\Services\QmsAuditArchive::PATH, 'nullable|string|regex:/^[a-f0-9]{24}$/i'));
        return response()->json(app(\App\Services\QmsAuditArchive::class)->tree($request->user(), $path))->header('Cache-Control', 'private, no-store');
    }

    public function tree(Request $request)
    {
        abort_if((int) $request->user()->roleId === 0, 403);
        // The tree evaluates many folder/unit pairs against the same read-only scope.
        $request->attributes->set('qms.cacheScopes', true);
        $browser = app(\App\Services\QmsBrowser::class);
        $documents = $this->access->summaryDocuments($request->user())->get(['departmentId', 'categoryId', 'recordType', 'fileSize']);
        $units = $this->access->organizationalUnits($request->user(), true)->orderBy('departmentName')->get();
        // Assignment eligibility may expose an empty workspace; documents still require their own grants.
        if ((int) $request->user()->roleId === 1) {
            $sharedUnits = app(\App\Services\OrganizationScope::class)->units()
                ->whereIn('_id', $this->access->ids($documents->pluck('departmentId')->all()))->get();
            $units = $units->merge($sharedUnits)->unique(fn ($unit) => (string) $unit->getKey())->sortBy('departmentName');
        }
        $collegeIds = $this->access->ids($units->pluck('collegeId')->filter()->unique()->all());
        $categories = QmsCategory::whereIn('collegeId', $collegeIds)->where('isActive', true)->orderBy('code')->get();
        app(\App\Services\QmsRequestReferences::class)->remember($categories);
        $folders = app(\App\Services\QmsFolderAccess::class);
        $evidenceCategories = $documents->pluck('categoryId')->map('strval')->all();
        foreach ($categories as $category) {
            $parent = $category; $seen = [];
            while ($parent && in_array((string) $parent->getKey(), $evidenceCategories, true) && !in_array((string) $parent->getKey(), $seen, true)) {
                $seen[] = (string) $parent->getKey();
                if ($parent->parentId) { $evidenceCategories[] = (string) $parent->parentId; }
                $parent = $categories->first(fn ($item) => (string) $item->getKey() === (string) $parent->parentId);
            }
        }
        $categories = $categories->filter(function ($category) use ($units, $folders, $request, $evidenceCategories) {
            if ($category->folderPolicy) { return app(\App\Services\QmsRepositoryPolicy::class)->permissions($request->user(), $category)['view']; }
            if (!$category->userManaged) { return true; }
            $unit = $units->first(fn ($unit) => (string) $unit->getKey() === (string) $category->departmentId);
            return $unit && $folders->permissions($request->user(), $unit, $category)['view']
                && ((int) $request->user()->roleId !== 2 || in_array((string) $category->getKey(), $evidenceCategories, true));
        });
        // Cast each document reference once instead of rescanning hydrated models for
        // every folder/unit pair. Counts retain the existing immediate-child semantics.
        $unitCounts = []; $categoryCounts = []; $storageBytes = 0;
        foreach ($documents as $document) {
            $unitKey = (string) $document->departmentId; $categoryKey = (string) $document->categoryId;
            $unitCounts[$unitKey] = ($unitCounts[$unitKey] ?? 0) + 1;
            $categoryCounts[$unitKey][$categoryKey] = ($categoryCounts[$unitKey][$categoryKey] ?? 0) + 1;
            if (!$document->recordType || $document->recordType === 'file') { $storageBytes += (int) $document->fileSize; }
        }
        $childIds = [];
        foreach ($categories as $category) { $childIds[(string) $category->parentId][] = (string) $category->getKey(); }
        $folderCounts = function ($category) use ($units, $categoryCounts, $childIds) {
            $ids = [(string) $category->getKey(), ...($childIds[(string) $category->getKey()] ?? [])];
            $counts = [];
            foreach ($units as $unit) {
                $key = (string) $unit->getKey(); $counts[$key] = 0;
                foreach ($ids as $id) { $counts[$key] += $categoryCounts[$key][$id] ?? 0; }
            }
            return $counts;
        };
        return response()->json([
            'actorId' => (string) $request->user()->getKey(),
            'repositoryFolders' => app(\App\Services\QmsRepositoryPolicy::class)->navigation($request->user()),
            'folderOptions' => app(\App\Services\QmsRepositoryPolicy::class)->options($request->user()),
            'homeUnitId' => (string) (($request->user()->archiveResponsibility === 'department_head' ? (($request->user()->archiveUnitIds ?? [])[0] ?? null) : null) ?: $request->user()->departmentId),
            'departmentUnitIds' => $browser->departmentUnits($request->user())->get(['_id'])->map(fn ($u) => (string) $u->getKey())->values(),
            'departmentSelection' => $browser->departmentIds($request->user()) === [] && $this->access->isAuditTeamLeader($request->user()),
            'assignedAudits' => $browser->assignments($request->user())
                ->map(fn ($a) => ['_id' => (string) $a->getKey(), 'name' => $a->title ?: $a->auditCode ?: 'Assigned audit', 'status' => $a->status])->values(),
            'auditorWorkspaces' => $browser->auditorWorkspaces($request->user()),
            'campus' => config('qms.campus'),
            'colleges' => College::whereIn('_id', $collegeIds)->get()->map(fn ($college) => ['_id' => (string) $college->getKey(), 'name' => $college->collegeName, 'code' => $college->collegeCode])->values(),
            'units' => $units->map(fn ($unit) => ['_id' => (string) $unit->getKey(), 'collegeId' => (string) $unit->collegeId,
                'name' => $unit->departmentName, 'unitType' => $unit->unitType, 'canCreate' => $this->access->canCreate($request->user(), $unit),
                'systemManaged' => true, 'folderPermissions' => $folders->permissions($request->user(), $unit),
                ...$browser->folderMetadata($unit, $request->user()),
                'count' => $unitCounts[(string) $unit->getKey()] ?? 0])->values(),
            'categories' => $categories->map(fn ($category) => ['_id' => (string) $category->getKey(), 'collegeId' => (string) $category->collegeId,
                'departmentId' => $category->departmentId ? (string) $category->departmentId : null,
                'unitId' => (string) (($request->user()->qmsStarredFolderUnits ?? [])[(string) $category->getKey()] ?? $category->departmentId
                    ?? $units->first(fn ($u) => (string) $u->collegeId === (string) $category->collegeId && $u->unitType === $category->unitType)?->getKey()),
                'userManaged' => (bool) $category->userManaged, 'classification' => $category->classification ?: 'department',
                'folderPolicy' => $category->folderPolicy,
                'folderPermissions' => $units->mapWithKeys(fn ($unit) => [(string) $unit->getKey() => $folders->permissions($request->user(), $unit, $category)])->all(),
                'parentId' => $category->parentId ? (string) $category->parentId : null, 'code' => $category->code, 'name' => $category->name,
                'unitType' => $category->unitType, 'provisional' => (bool) $category->provisional,
                ...$browser->folderMetadata($category, $request->user()),
                'counts' => $folderCounts($category)])->values(),
            'total' => $documents->count(),
            'archiveStorageBytes' => $storageBytes,
            'canManageOrganization' => $this->access->isAuditTeamLeader($request->user()),
            'canConfigureCategories' => false,
            'canViewDocuments' => (int) $request->user()->roleId !== 0,
            'preferredView' => $this->access->isAuditTeamLeader($request->user()) ? 'cycles' : ((int) $request->user()->roleId === 2 ? 'assigned' : 'my'),
            'ownershipReviewRequired' => (int) $request->user()->roleId !== 0
                && $request->user()->archiveResponsibility !== 'cluster_administrator'
                && Department::find($request->user()->departmentId)?->unitType === 'legacy_unclassified',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function show(Request $request, string $id)
    {
        $context = app(\App\Services\QmsAuditArchive::class);
        $document = $context->applyContext($this->access->documents($request->user()), $request->user(), $request)->where('_id', MongoId::parse($id))->firstOrFail();
        $this->logs->record($request, 'Viewed QMS document metadata', 'archive_document', $document->getKey());
        $group = MongoId::parse((string) ($document->versionGroupId ?? $document->getKey()));
        $versions = $context->applyContext($this->access->documents($request->user()), $request->user(), $request)->where(fn ($query) => $query->where('versionGroupId', $group)->orWhere('_id', $group))
            ->orderBy('versionNumber', 'desc')->get()->map(fn ($version) => $this->presenter->document($version, $request->user()));
        $activity = AuditLog::where('entityType', 'archive_document')->where('entityId', MongoId::parse((string) $document->getKey()))->orderBy('createdAt', 'desc')->limit(30)
            ->get(['action', 'userName', 'createdAt'])->map(fn ($entry) => ['action' => $entry->action, 'actor' => $entry->userName, 'at' => $entry->createdAt?->toIso8601String()]);
        $options = ['accounts' => [], 'audits' => []];
        if ($this->access->canManage($request->user(), $document)) {
            $options['audits'] = Audit::where('departmentId', MongoId::parse((string) $document->departmentId))->get(['auditCode', 'auditorId', 'departmentId', 'status'])
                ->filter(function ($audit) use ($document) {
                    $auditor = User::find($audit->auditorId);
                    return $auditor && app(\App\Services\QmsRepositoryPolicy::class)->assigned($auditor, $audit);
                })->map(fn ($audit) => ['_id' => (string) $audit->getKey(), 'reference' => $audit->auditCode ?: 'Assigned audit'])->values();
        }
        return response()->json(['data' => $this->presenter->document($document, $request->user()), 'versions' => $versions, 'activity' => $activity, 'accessOptions' => $options])->header('Cache-Control', 'private, no-store');
    }

    public function star(Request $request, string $id)
    {
        $document = $this->access->documents($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        $data = $request->validate(['starred' => 'required|boolean']);
        $user = $request->user();
        $user->getConnection()->getMongoDB()->selectCollection($user->getTable())->updateOne(
            ['_id' => MongoId::parse((string) $user->getKey())],
            [$data['starred'] ? '$addToSet' : '$pull' => ['qmsStarredIds' => $data['starred'] ? (string) $document->getKey()
                : ['$in' => app(\App\Services\QmsDocumentActions::class)->chain($document)->get(['_id'])->map(fn ($d) => (string) $d->getKey())->all()]]]
        );
        return response()->json(['isStarred' => $data['starred']])->header('Cache-Control', 'private, no-store');
    }

    public function updateDocument(Request $request, string $id)
    {
        $document = $this->access->documents($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        $data = $request->validate(['operation' => 'required|in:rename,move', 'name' => 'required_if:operation,rename|string|max:255|not_regex:/[\x00-\x1f\x7f]/u',
            'folderId' => 'required_if:operation,move|string|regex:/^[a-f0-9]{24}$/i']);
        $actions = app(\App\Services\QmsDocumentActions::class);
        return \Illuminate\Support\Facades\DB::connection('mongodb')->transaction(function () use ($request, $document, $data, $actions) {
            $actions->lock($document);
            abort_unless($actions->capabilities($request->user(), $document)['can'.ucfirst($data['operation'])], 403, 'This record is protected or the action is not permitted.');
            if ($data['operation'] === 'rename') {
                abort_if(trim($data['name']) === '', 422, 'Enter a document name.');
                $document->title = trim($data['name']); $document->save();
            } else { $actions->move($request->user(), $document, $data['folderId']); }
            $this->logs->record($request, ucfirst($data['operation']).' QMS document', 'archive_document', $document->getKey());
            return response()->json(['data' => $this->presenter->document($document, $request->user())])->header('Cache-Control', 'private, no-store');
        }, 3);
    }

    public function deleteDocument(Request $request, string $id)
    {
        $document = $this->access->documents($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        $actions = app(\App\Services\QmsDocumentActions::class);
        return \Illuminate\Support\Facades\DB::connection('mongodb')->transaction(function () use ($request, $document, $actions) {
            $actions->lock($document);
            abort_unless($actions->capabilities($request->user(), $document)['canDelete'], 403, 'Audit evidence, active editor records and protected records must be retained.');
            $actions->chain($document)->update(['deletedAt' => now()->utc(), 'deletedByUserId' => $request->user()->getKey()]);
            $this->logs->record($request, 'Soft deleted QMS document', 'archive_document', $document->getKey());
            return response()->json(['message' => 'Document removed. Stored versions are retained.'])->header('Cache-Control', 'private, no-store');
        }, 3);
    }

    public function permissions(Request $request, string $id)
    {
        $document = $this->access->documents($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless($this->access->canManage($request->user(), $document), 403);
        abort_unless(app(\App\Services\QmsDocumentIdentity::class)->ordinaryMutationAllowed($document), 403, 'This revision is official or its status is unresolved.');
        $data = $request->validate(['visibility' => 'required|in:owner,department,college,restricted', 'downloadAllowed' => 'required|boolean',
            'accessUserIds' => 'present|array|max:100', 'accessUserIds.*' => 'string|regex:/^[a-f0-9]{24}$/i|distinct']);
        abort_if(!empty($data['accessUserIds']), 422, 'Responsibility-scoped document grants are not available until authorization is confirmed.');
        // Retain legacy grant data as evidence; it is not an active authorization branch.
        unset($data['accessUserIds']);
        $folder = $document->categoryId ? QmsCategory::find($document->categoryId) : null;
        if ($folder) {
            abort_unless(in_array($data['visibility'], app(\App\Services\QmsFolderAccess::class)->allowedVisibility($folder), true), 422, 'Document visibility cannot exceed its folder classification.');
        }
        $document->fill($data)->save();
        $this->logs->record($request, 'Updated QMS document permissions', 'archive_document', $document->getKey());
        return response()->json(['data' => $this->presenter->document($document, $request->user())]);
    }

    public function share(Request $request, string $id)
    {
        $document = $this->access->documents($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless($this->access->canManage($request->user(), $document), 403);
        abort_unless(app(\App\Services\QmsDocumentIdentity::class)->ordinaryMutationAllowed($document), 403, 'Official distribution and unresolved revisions require confirmed authority.');
        $data = $request->validate(['auditId' => 'required|string|regex:/^[a-f0-9]{24}$/i']);
        $audit = Audit::where('_id', MongoId::parse($data['auditId']))->where('departmentId', MongoId::parse((string) $document->departmentId))->firstOrFail();
        $auditor = User::find($audit->auditorId);
        abort_unless($auditor && app(\App\Services\QmsRepositoryPolicy::class)->assigned($auditor, $audit), 403);
        $document->getConnection()->getMongoDB()->selectCollection($document->getTable())->updateOne(['_id' => MongoId::parse((string) $document->getKey())], ['$addToSet' => ['sharedAuditIds' => MongoId::parse((string) $audit->getKey())]]);
        $this->logs->record($request, 'Shared QMS evidence with assigned audit', 'archive_document', $document->getKey());
        return response()->json(['message' => 'Evidence shared only with the assigned auditor for this audit.']);
    }

    public function revokeShare(Request $request, string $id, string $auditId)
    {
        $document = $this->access->documents($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless($this->access->canManage($request->user(), $document), 403);
        $document->getConnection()->getMongoDB()->selectCollection($document->getTable())->updateOne(['_id' => MongoId::parse((string) $document->getKey())], ['$pull' => ['sharedAuditIds' => MongoId::parse($auditId)]]);
        $this->logs->record($request, 'Revoked explicit QMS audit share', 'archive_document', $document->getKey());
        return response()->json(['message' => 'Explicit audit share revoked. Existing evidence already submitted through an audit remains governed by that audit.']);
    }

    public function organization(Request $request)
    {
        abort_unless($this->access->isAuditTeamLeader($request->user()), 403);
        return response()->json(['users' => app(\App\Services\RoleScopeService::class)->users($request->user())->where('isActive', true)->get(['fullName', 'email', 'roleId', 'departmentId', 'archiveResponsibility', 'archiveUnitIds', 'archiveCollegeIds', 'archiveCluster'])
            ->map(fn ($user) => ['_id' => (string) $user->getKey(), 'name' => $user->fullName, 'email' => $user->email, 'roleId' => $user->roleId,
                'departmentId' => $user->departmentId ? (string) $user->departmentId : null, 'cluster' => $user->archiveCluster,
                'responsibility' => $user->archiveResponsibility ?: 'faculty_staff', 'unitIds' => array_map('strval', $user->archiveUnitIds ?? []), 'collegeIds' => array_map('strval', $user->archiveCollegeIds ?? [])]),
            'responsibilities' => config('qms.responsibilities'), 'clusters' => collect(app(\App\Services\IqaClusterRegistry::class)->options())->pluck('name', 'id')->all()]);
    }

    public function assign(Request $request, string $id)
    {
        abort_unless($this->access->isAuditTeamLeader($request->user()), 403);
        $user = app(\App\Services\RoleScopeService::class)->users($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        abort_if((int) $user->roleId === 2 && !in_array($request->input('responsibility'), ['department_head', 'faculty_staff'], true), 422, 'Auditors may retain an independent department chair responsibility.');
        $data = $request->validate(['responsibility' => ['required', Rule::in(config('qms.responsibilities'))],
            'cluster' => ['nullable', 'string', 'max:100'],
            'unitIds' => 'present|array|max:50', 'unitIds.*' => 'string|regex:/^[a-f0-9]{24}$/i|distinct',
            'collegeIds' => 'present|array|max:20', 'collegeIds.*' => 'string|regex:/^[a-f0-9]{24}$/i|distinct']);
        $assignment = app(\App\Services\UserOrganization::class)->validate((int) $user->roleId, $data['responsibility'], $data['unitIds'], $data['collegeIds'], $data['cluster'] ?? null, $user->archiveCluster);
        $scope = app(\App\Services\OrganizationScope::class);
        foreach ($data['unitIds'] as $unitId) { abort_unless($scope->manages($request->user(), $unitId), 403); }
        foreach ($data['collegeIds'] as $collegeId) { abort_unless($scope->managesCollege($request->user(), $collegeId), 403); }
        if ($data['responsibility'] === 'cluster_administrator') {
            foreach ($scope->colleges()->whereIn('_id', $scope->values(app(\App\Services\IqaClusterRegistry::class)->archiveCollegeIds($user)))->get() as $college) { abort_unless($scope->managesCollege($request->user(), $college->getKey()), 403); }
        }
        $user->fill($assignment)->save();
        $this->logs->record($request, 'Assigned scoped QMS position', 'user', $user->getKey());
        return response()->json(['message' => 'Position updated. Authentication role is unchanged.']);
    }

    public function updateCategory(Request $request, string $id)
    {
        abort(403, 'System QMS categories are protected. Manage user subfolders through the scoped folder operations.');
    }
}
