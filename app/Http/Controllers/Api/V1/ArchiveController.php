<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ArchiveDocument;
use App\Models\ComplianceCheck;
use App\Models\Department;
use App\Models\Notification;
use App\Models\User;
use App\Services\ArchiveEncryptionService;
use App\Services\AuditLogService;
use App\Services\CounterService;
use App\Services\RoleScopeService;
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

class ArchiveController extends Controller
{
    private const MIME_TYPES = \App\Services\ArchiveFileStorage::MIME_TYPES;

    public function __construct(
        private readonly RoleScopeService $scopes,
        private readonly CounterService $counters,
        private readonly ArchiveEncryptionService $encryption,
        private readonly AuditLogService $auditLogs,
    ) {}

    public function index(Request $request)
    {
        // Listing is read-only; reuse the same scope across the page's authorization checks.
        $request->attributes->set('qms.cacheScopes', true);
        $request->validate(['search' => 'nullable|string|max:120', 'collegeId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i', 'unitId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'categoryId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i', 'recordType' => 'nullable|in:file,digital-reference,physical-original',
            'view' => 'nullable|in:my,shared,audit,recent,starred,department,cycles,assigned,auditors', 'sort' => 'nullable|in:newest,oldest,name,modified',
            'workspaceAuditorId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'auditId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i', 'scope' => 'nullable|in:current,authorized']);
        $request->validate(['repositoryArea' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Services\QmsLogicalAreas::AREAS))]]);
        $query = app(\App\Services\QmsAuditArchive::class)->applyContext($this->scopes->archives($request->user()), $request->user(), $request);
        if ($request->filled('repositoryArea')) { $query->where('repositoryArea', $request->query('repositoryArea')); }
        $actorIds = [MongoId::parse((string) $request->user()->getKey()), (string) $request->user()->getKey()];
        $browser = app(\App\Services\QmsBrowser::class);
        if ($request->query('view') === 'auditors') {
            abort_unless(app(\App\Services\QmsRepositoryPolicy::class)->leader($request->user()), 403);
            $workspace = collect($browser->auditorWorkspaces($request->user()))->firstWhere('_id', $request->query('workspaceAuditorId'));
            $folders = app(\App\Services\QmsRepositoryPolicy::class)->navigation($request->user());
            $folderIds = array_column(array_filter($folders, fn ($folder) => $workspace && empty($folder['navigationOnly'])
                && ($folder['auditorId'] ?? null) === $workspace['_id']
                && ((in_array($folder['auditAssignmentId'] ?? null, $workspace['assignmentIds'], true)
                        && in_array($folder['folderPolicy'], ['notes', 'evidence'], true))
                    || (!empty($folder['workspaceArea']) && empty($folder['auditAssignmentId'])))), '_id');
            $workspaceRootIds = array_column(array_filter($folders, fn ($folder) => $workspace && empty($folder['navigationOnly'])
                && ($folder['auditorId'] ?? null) === $workspace['_id'] && !empty($folder['workspaceArea'])
                && empty($folder['auditAssignmentId'])), '_id');
            $query->whereIn('categoryId', app(\App\Services\QmsArchiveAccess::class)->ids($folderIds));
        }
        $recentIds = $request->query('view') === 'recent' ? app(\App\Services\QmsRecentDocuments::class)->ids($request->user()) : [];
        if ($request->query('view') === 'department') {
            $own = $browser->departmentUnits($request->user())->get(['_id'])->map(fn ($u) => $u->getKey())->all();
            $query->whereIn('departmentId', array_merge(app(\App\Services\QmsArchiveAccess::class)->ids($own), array_map('strval', $own)));
        }
        if (in_array($request->query('view'), ['cycles', 'assigned'], true)) {
            $folders = app(\App\Services\QmsRepositoryPolicy::class)->navigation($request->user());
            $assignments = $browser->assignments($request->user())->map(fn ($a) => (string) $a->getKey())->all();
            $folderIds = $request->query('view') === 'assigned'
                ? array_column(array_filter($folders, fn ($f) => in_array($f['auditAssignmentId'] ?? null, $assignments, true) && in_array($f['folderPolicy'], ['evidence', 'notes'], true)), '_id')
                : $browser->auditFolderIds($folders);
            $query->where(function ($q) use ($folderIds, $request) {
                $q->whereIn('categoryId', app(\App\Services\QmsArchiveAccess::class)->ids($folderIds));
                if ($request->query('view') === 'cycles') {
                    $q->orWhereNotNull('auditId')->orWhereRaw(['sharedAuditIds.0' => ['$exists' => true]])
                        ->orWhereIn('_id', app(\App\Services\QmsArchiveAccess::class)->referencedEvidenceIds($request->user()));
                }
            });
        }
        // Views only narrow the authorized query; saved references never grant access.
        if ($request->query('view') === 'shared') {
            $query->whereIn('accessUserIds', $actorIds);
        } elseif ($request->query('view') === 'starred') {
            $groups = app(\App\Services\QmsArchiveAccess::class)->ids($browser->starredGroups($request->user()));
            $query->where(fn ($q) => $q->whereIn('_id', $groups)->orWhereIn('versionGroupId', array_merge($groups, array_map('strval', $groups))));
        } elseif ($request->query('view') === 'recent') {
            $query->whereIn('_id', app(\App\Services\QmsArchiveAccess::class)->ids($recentIds));
        } elseif ($request->query('view') === 'audit' && !$request->filled('planId') && !$request->filled('auditId')) {
            if ((int) $request->user()->roleId !== 2) {
                $query->whereRaw(['$or' => [
                    ['sharedAuditIds.0' => ['$exists' => true]],
                    ['auditId' => ['$exists' => true, '$ne' => null]],
                    ['_id' => ['$in' => app(\App\Services\QmsArchiveAccess::class)->referencedEvidenceIds($request->user())]],
                ]]);
            }
        }
        if ($request->filled('collegeId')) { $query->where('collegeId', MongoId::parse($request->query('collegeId'))); }
        if ($request->filled('unitId')) { $query->whereIn('departmentId', [MongoId::parse($request->query('unitId')), $request->query('unitId')]); }
        if ($request->query('scope') === 'current' && in_array($request->query('view'), ['my', 'department'], true) && $request->filled('unitId')) {
            $parentId = $request->query('categoryId');
            $unit = app(\App\Services\QmsRequestReferences::class)->find(Department::class, $request->query('unitId'));
            $categoryIds = $unit ? $browser->workspaceCategoryIds($unit, $parentId) : [];
            if ($parentId) { $categoryIds[] = $parentId; }
            $categoryReferences = array_merge(app(\App\Services\QmsArchiveAccess::class)->ids($categoryIds), $categoryIds);
            $query->where(function ($q) use ($categoryReferences, $parentId) {
                $q->whereIn('categoryId', $categoryReferences);
                if (!$parentId) { $q->orWhereNull('categoryId'); }
            });
        } elseif ($request->filled('categoryId')) {
            $query->whereIn('categoryId', [MongoId::parse($request->query('categoryId')), $request->query('categoryId')]);
        } elseif ($request->query('scope') === 'current' && $request->query('view') === 'auditors') {
            $rootIds = $workspaceRootIds ?? [];
            $query->whereIn('categoryId', array_merge(app(\App\Services\QmsArchiveAccess::class)->ids($rootIds), $rootIds));
        } elseif ($request->query('scope') === 'current' && in_array($request->query('view'), ['my', 'department', 'cycles', 'assigned'], true)) {
            $query->whereNull('categoryId');
        }
        if ($request->filled('categoryId')) {
            $category = app(\App\Services\QmsRequestReferences::class)->find(\App\Models\QmsCategory::class, $request->query('categoryId'));
            if ($category?->cycleKey) {
                $folder = collect($folders ?? app(\App\Services\QmsRepositoryPolicy::class)->navigation($request->user()))->firstWhere('_id', $request->query('categoryId'));
                if (!$folder || ($folder['navigationOnly'] ?? false)) { $query->whereRaw(['_id' => null]); }
            }
        }
        if (!in_array($request->query('view'), ['audit', 'recent'], true)) { $query = $browser->latest($query); }
        if ($request->filled('recordType')) {
            if ($request->query('recordType') === 'file') { $query->where(fn ($q) => $q->where('recordType', 'file')->orWhereNull('recordType')); }
            else { $query->where('recordType', $request->query('recordType')); }
        }
        if ($request->filled('department')) {
            $departmentCode = (string) $request->query('department');
            $department = Department::where('departmentCode', $departmentCode)->first();
            if (! $department) {
                return response()->json(['data' => [], 'meta' => ['total' => 0]]);
            }
            $query->where('departmentId', MongoId::parse((string) $department->getKey()));
        }
        if ($request->filled('referenceStandard')) {
            $query->where('referenceStandard', $request->query('referenceStandard'));
        }
        if ($request->filled('search')) {
            $search = '/'.preg_quote(trim((string) $request->query('search')), '/').'/i';
            $query->where(function ($query) use ($search) {
                $query->where('originalName', 'regex', $search)
                    ->orWhere('fileCode', 'regex', $search)->orWhere('title', 'regex', $search)->orWhere('documentReference', 'regex', $search);
            });
        }
        if ($request->filled('dateFilter')) {
            if ($request->query('dateFilter') === 'Last 30 Days') {
                $query->where('createdAt', '>=', now()->utc()->subDays(30));
            } elseif ($request->query('dateFilter') === 'This Quarter') {
                $query->where('createdAt', '>=', now()->utc()->startOfQuarter());
            }
        }

        $sort = $request->query('sort', 'newest');
        if ($request->query('view') === 'recent') {
            $rank = array_flip($recentIds);
            $recent = $query->get()->sortBy(fn ($document) => $rank[(string) $document->getKey()])->unique(fn ($document) => (string) ($document->versionGroupId ?: $document->getKey()))->take(5)->values();
            $page = new \Illuminate\Pagination\LengthAwarePaginator($recent, $recent->count(), 5, 1);
        } else {
            $page = $query->orderBy($sort === 'name' ? 'title' : ($sort === 'modified' ? 'updatedAt' : 'createdAt'), in_array($sort, ['newest', 'modified'], true) ? 'desc' : 'asc')->orderBy('_id')
                ->paginate(min(max((int) $request->query('perPage', 20), 1), 100));
        }

        $rows = collect($page->items());
        $references = app(\App\Services\QmsRequestReferences::class);
        $references->prime(Department::class, $rows->pluck('departmentId')->all());
        $references->prime(User::class, $rows->pluck('uploadedByUserId')->all());
        $references->prime(\App\Models\QmsCategory::class, $rows->pluck('categoryId')->all());
        $capabilities = app(\App\Services\QmsDocumentActions::class)->presentationCapabilities($rows);
        return response()->json([
            // These rows came from the current request's authoritative authorized query.
            'data' => $rows->map(fn (ArchiveDocument $archive) => app(\App\Services\QmsArchivePresenter::class)->document($archive, $request->user(), true, $capabilities[(string) $archive->getKey()] ?? null)),
            'meta' => [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => $page->lastPage(),
            ],
        ])->header('Cache-Control', 'private, no-store');
    }

    public function upload(Request $request)
    {
        if ($request->input('purpose') === 'qms') { return $this->storeQms($request); }
        $data = $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'checkId' => ['required_without:auditId', 'nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'auditId' => ['required_without:checkId', 'nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'requestId' => ['required_with:auditId', 'string', 'uuid'],
            'copyAuthorized' => ['sometimes', 'accepted'],
            // Findings store the auditor's criterion. The exact check match below is authoritative.
            'referenceStandard' => $request->filled('auditId')
                ? ['required', 'string', 'in:ARTA-3days,ARTA-7days,ARTA-20days,ISO9001-9.2']
                : ['required', 'string', 'max:2000'],
            'tags' => ['sometimes', 'array'],
            'tags.*' => ['string', 'max:50'],
        ]);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());
        $mimeType = self::MIME_TYPES[$extension] ?? null;
        $contents = $file->getContent();
        if (! $mimeType || ! $this->matchesFileSignature($extension, $contents)) {
            throw ValidationException::withMessages([
                'file' => 'The file extension and detected MIME type do not match an allowed format.',
            ]);
        }

        $actor = $request->user();
        $check = null; $audit = null;
        if (!empty($data['auditId'])) {
            $request->validate(['copyAuthorized' => 'required|accepted']);
            abort_unless((int) $actor->roleId === 3, 403);
            $workflow = app(\App\Services\AuditeeEvidenceService::class);
            $audit = $workflow->audit($actor, $data['auditId']);
            $index = $workflow->requestIndex($audit, $data['requestId'], $actor);
            $evidenceRequest = $audit->evidenceRequests[$index];
            $reqStandard = $evidenceRequest['referenceStandard'] ?? 'ISO9001-9.2';
            if (!in_array($reqStandard, ['ARTA-3days', 'ARTA-7days', 'ARTA-20days', 'ISO9001-9.2'], true)) {
                $reqStandard = 'ISO9001-9.2';
            }
            abort_unless(in_array($audit->status, ['draft', 'ready', 'returned'], true)
                && in_array($evidenceRequest['status'], ['requested', 'needs_information'], true)
                && ($evidenceRequest['allowUpload'] ?? false)
                && $reqStandard === $data['referenceStandard'], 403);
        } else {
        $check = ComplianceCheck::find(MongoId::parse($data['checkId'], 'checkId'));
        if (! $check || $check->referenceStandard !== $data['referenceStandard']) {
            throw ValidationException::withMessages([
                'checkId' => 'The selected check does not match the selected standard.',
            ]);
        }
        $this->authorizeCheckUpload($actor, $check);
        }

        $departmentId = MongoId::parse((string) ($audit ?? $check)->departmentId, 'departmentId');
        $plaintext = $contents;
        $checksum = hash('sha256', $plaintext);
        $encrypted = $this->encryption->encrypt($plaintext);
        $fileCode = $this->counters->next('ARCH', yearly: true);
        $path = "archives/{$fileCode}.enc";
        if (! $this->writeEncryptedFile($path, $encrypted['ciphertext'])) {
            throw new \RuntimeException('Unable to write the encrypted archive.');
        }

        $archive = null;
        try {
            $archive = ArchiveDocument::create([
                'recordType' => 'file',
                'fileCode' => $fileCode,
                'originalName' => basename($file->getClientOriginalName()),
                'encryptedPath' => $path,
                'mimeType' => $mimeType,
                'fileSize' => $file->getSize(),
                'checksum' => $checksum,
                'departmentId' => $departmentId,
                'ownershipVerified' => Department::find($departmentId)?->ownershipVerified === true,
                'collegeId' => Department::find($departmentId)?->collegeId,
                'uploadedByUserId' => $actor->getKey(),
                'referenceStandard' => $data['referenceStandard'],
                'tags' => $data['tags'] ?? [],
                'isEncrypted' => true,
                'encryptionIv' => $encrypted['iv'],
                'encryptionTag' => $encrypted['tag'],
                'encryptionKeyId' => $encrypted['keyId'],
                'auditId' => $audit ? (string) $audit->getKey() : null,
                'requestId' => $data['requestId'] ?? null,
            ]);

            if ($check) {
            $linked = $check->getConnection()->getMongoDB()
                ->selectCollection($check->getTable())
                ->updateOne(
                    \App\Services\CorrectiveActionWorkflow::evidenceWriteFilter($check),
                    ['$addToSet' => ['linkedArchiveIds' => $archive->getKey()]],
                );
            if ($linked->getMatchedCount() !== 1) {
                abort(409, 'The selected check is no longer eligible for evidence.');
            }
            }

            if ($check && (int) $actor->roleId === 3) {
                Notification::create([
                    'recipientUserId' => $check->auditorId,
                    'senderUserId' => $actor->getKey(),
                    'type' => 'evidence_uploaded',
                    'title' => 'Evidence uploaded',
                    'message' => "{$actor->fullName} uploaded evidence for {$check->checkCode}.",
                    'relatedCheckId' => $check->getKey(),
                    'isRead' => false,
                ]);
            }

            $this->auditLogs->record($request, 'Uploaded archive evidence', 'archive_document', $archive->getKey());
        } catch (Throwable $exception) {
            if ($archive) {
                $archive->delete();
            }
            $this->deleteEncryptedFile($path);
            throw $exception;
        }

        return response()->json(['data' => $this->serialize($archive)], 201);
    }

    public function download(Request $request, string $id)
    {
        $archive = app(\App\Services\QmsAuditArchive::class)->applyContext(app(\App\Services\QmsArchiveAccess::class)->documents($request->user(), true), $request->user(), $request)->where('_id', MongoId::parse($id))->firstOrFail();
        $plaintext = $this->decryptAndVerify($archive);
        $this->auditLogs->record($request, 'Accessed authorized archive file', 'archive_document', $archive->getKey());

        return \App\Http\Middleware\MobileSync::verifiedFile($request, $plaintext, $archive->checksum, [
            'Content-Type' => $archive->mimeType,
            'Content-Disposition' => 'attachment; filename="'.addslashes($archive->originalName).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function preview(Request $request, string $id)
    {
        $archive = app(\App\Services\QmsAuditArchive::class)->applyContext(
            app(\App\Services\QmsArchiveAccess::class)->documents($request->user(), true), $request->user(), $request,
        )->where('_id', MongoId::parse($id))->firstOrFail();
        abort_unless(in_array($archive->mimeType, ['application/pdf', 'image/jpeg', 'image/png'], true), 415,
            'Preview is available only for PDF, JPEG, and PNG files.');

        $plaintext = $this->decryptAndVerify($archive);
        $filename = basename((string) $archive->originalName);
        $fallback = preg_replace('/[^A-Za-z0-9._-]/', '_', $filename) ?: 'evidence';
        $this->auditLogs->record($request, 'Previewed authorized archive file', 'archive_document', $archive->getKey());

        return \App\Http\Middleware\MobileSync::verifiedFile($request, $plaintext, $archive->checksum, [
            'Content-Type' => $archive->mimeType,
            'Content-Disposition' => 'inline; filename="'.$fallback.'"; filename*=UTF-8\'\''.rawurlencode($filename),
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox; frame-ancestors 'self'",
        ]);
    }

    public function verifyChecksum(Request $request, string $id)
    {
        $archive = app(\App\Services\QmsAuditArchive::class)->applyContext(app(\App\Services\QmsArchiveAccess::class)->documents($request->user(), true), $request->user(), $request)->where('_id', MongoId::parse($id))->firstOrFail();
        $this->decryptAndVerify($archive);

        return response()->json(['isVerified' => true]);
    }

    public function version(Request $request, string $id)
    {
        $previous = $this->findInScope($request, $id);
        abort_if($previous->planSupportingFor || $previous->auditPlanInline, 403, 'Use the editable audit plan attachment workflow.');
        abort_unless(app(\App\Services\QmsArchiveAccess::class)->canManage($request->user(), $previous)
            || app(\App\Services\DocumentEditorAccess::class)->canEdit($request->user(), $previous), 403);
        return $this->storeQms($request, $previous);
    }

    private function storeQms(Request $request, ?ArchiveDocument $previous = null)
    {
        // Serialize uploads and repository moves/deletions on the same existing college record.
        $repositoryFolder = \App\Models\QmsCategory::find($request->input('categoryId'));
        if ($repositoryFolder?->folderPolicy) {
            if ($request->attributes->get('onlyofficeSave') === true) {
                \App\Models\College::where('_id', $repositoryFolder->collegeId)->increment('qmsFolderRevision');
                return $this->storeQmsRecord($request, $previous);
            }
            return \Illuminate\Support\Facades\DB::connection('mongodb')->transaction(function () use ($request, $previous, $repositoryFolder) {
                \App\Models\College::where('_id', $repositoryFolder->collegeId)->increment('qmsFolderRevision');
                return $this->storeQmsRecord($request, $previous);
            }, 3);
        }
        $request->validate(['unitId' => 'required|string|regex:/^[a-f0-9]{24}$/i']);
        // The authenticated ONLYOFFICE callback already owns the MongoDB transaction.
        if ($request->attributes->get('onlyofficeSave') === true) {
            Department::where('_id', MongoId::parse($request->input('unitId')))->increment('qmsFolderRevision');
            return $this->storeQmsRecord($request, $previous);
        }
        return \Illuminate\Support\Facades\DB::connection('mongodb')->transaction(function () use ($request, $previous) {
            Department::where('_id', MongoId::parse($request->input('unitId')))->increment('qmsFolderRevision');
            return $this->storeQmsRecord($request, $previous);
        }, 3);
    }

    private function storeQmsRecord(Request $request, ?ArchiveDocument $previous = null)
    {
        $immediateCorrection = $request->boolean('immediateCorrection');
        $requiredForImmediateCorrection = \Illuminate\Validation\Rule::requiredIf($immediateCorrection);
        $data = $request->validate([
            'unitId' => 'required|string|regex:/^[a-f0-9]{24}$/i', 'categoryId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'checkId' => [$requiredForImmediateCorrection, 'nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'immediateCorrection' => 'sometimes|boolean',
            'title' => [$immediateCorrection ? 'nullable' : 'required', 'string', 'max:255'],
            'description' => 'nullable|string|max:3000',
            'documentClass' => ['nullable', \Illuminate\Validation\Rule::in(\App\Services\QmsDocumentIdentity::CLASSES)],
            'repositoryArea' => ['nullable', \Illuminate\Validation\Rule::in(array_keys(\App\Services\QmsLogicalAreas::AREAS))],
            'referenceKind' => ['nullable', \Illuminate\Validation\Rule::in(['standard', 'dpm'])],
            'registrationMode' => 'nullable|in:working,external_approved',
            'source' => 'required_if:registrationMode,external_approved|nullable|string|max:1000',
            'sourceRevision' => 'required_if:registrationMode,external_approved|nullable|string|max:255',
            'approvalAuthority' => 'required_if:registrationMode,external_approved|nullable|string|max:255',
            'approvalReference' => 'required_if:registrationMode,external_approved|nullable|string|max:500',
            'approvalDate' => 'required_if:registrationMode,external_approved|nullable|date_format:Y-m-d|before_or_equal:today',
            'effectiveDate' => 'required_if:registrationMode,external_approved|nullable|date_format:Y-m-d|before_or_equal:today',
            'recordType' => 'required|in:file,digital-reference,physical-original',
            'documentReference' => 'required_if:recordType,digital-reference|nullable|string|max:500',
            'physicalLocation' => 'required_if:recordType,physical-original|nullable|string|max:500',
            'visibility' => 'required|in:owner,department,college,restricted', 'downloadAllowed' => 'sometimes|boolean',
            'accessUserIds' => 'sometimes|array|max:100', 'accessUserIds.*' => 'string|regex:/^[a-f0-9]{24}$/i|distinct',
        ]);
        $access = app(\App\Services\QmsArchiveAccess::class);
        if (!empty($data['referenceKind'])) {
            abort_unless(($data['documentClass'] ?? null) === 'controlled_reference' && $data['recordType'] === 'file'
                && ($data['repositoryArea'] ?? null) === 'reference_standards' && filled($data['documentReference'] ?? null),
                422, 'Reference standards and DPMs require a file, document code, and controlled-reference classification.');
        }
        abort_if(!$previous && !empty($data['accessUserIds']), 422, 'Responsibility-scoped document grants are not available until authorization is confirmed.');
        $unit = Department::findOrFail(MongoId::parse($data['unitId']));
        $externalRegistration = ($data['registrationMode'] ?? null) === 'external_approved';
        if ($externalRegistration) {
            $request->validate(['approvalAttested' => 'required|accepted']);
            abort_if($previous || !empty($data['checkId']) || empty($data['referenceKind']), 422, 'Register an approved external reference as a new reference file.');
            $registrant = User::query()->findOrFail($request->user()->getKey());
            abort_unless(app(\App\Services\QmsRepositoryPolicy::class)->leader($registrant)
                && app(\App\Services\OrganizationScope::class)->manages($registrant, $unit->getKey()), 403,
                'Only an authorized ATL for this department or office can register an approved external reference.');
        }
        $category = !empty($data['categoryId']) ? \App\Models\QmsCategory::where('_id', MongoId::parse($data['categoryId']))->where('isActive', true)
            ->where('collegeId', MongoId::parse((string) $unit->collegeId))
            ->where(fn ($q) => $q->where('unitType', $unit->unitType)->orWhere('folderPolicy', 'administration'))->firstOrFail() : null;
        $folderPermissions = app(\App\Services\QmsFolderAccess::class)->permissions($request->user(), $unit, $category);
        $check = null;
        if (!empty($data['checkId'])) {
            abort_if($previous || $data['recordType'] !== 'file', 422, 'Corrective evidence must be a new file.');
            $check = ComplianceCheck::findOrFail(MongoId::parse($data['checkId']));
            $this->authorizeCheckUpload($request->user(), $check, $immediateCorrection);
            abort_unless((string) $check->departmentId === (string) $unit->getKey(), 422, 'The finding must belong to this folder department.');
            $data['visibility'] = 'owner';
            $data['accessUserIds'] = [];
        }
        $correctiveRootUpload = !$category && $check && $folderPermissions['view'];
        abort_unless($correctiveRootUpload || ((!$category || $category->userManaged || ($category->classification && $category->classification !== 'department')) ? $folderPermissions['upload'] : ($access->canCreate($request->user(), $unit) || $folderPermissions['upload'])), 403);
        if ($category) {
            $allowed = app(\App\Services\QmsFolderAccess::class)->allowedVisibility($category);
            abort_unless(in_array($previous?->visibility ?: $data['visibility'], $allowed, true), 422, 'Document visibility cannot exceed its folder classification.');
        }
        if ($previous) {
            abort_unless((string) $previous->departmentId === (string) $unit->getKey() && ($previous->recordType ?: 'file') === $data['recordType'], 422);
            abort_if(array_key_exists('documentClass', $data) && $data['documentClass'] !== $previous->documentClass, 422, 'A working revision cannot change document class.');
            abort_if(array_key_exists('repositoryArea', $data) && $data['repositoryArea'] !== $previous->repositoryArea, 422, 'A working revision cannot change its logical area.');
            abort_if(array_key_exists('referenceKind', $data) && $data['referenceKind'] !== $previous->referenceKind, 422, 'A working revision cannot change its reference type.');
        }
        $path = null;
        $fileData = [];
        $code = $this->counters->next('ARCH', yearly: true);
        if ($data['recordType'] === 'file') {
            $request->validate(['file' => 'required|file|max:20480', 'copyAuthorized' => 'required|accepted']);
            $file = $request->file('file');
            $extension = strtolower($file->getClientOriginalExtension());
            abort_unless(isset(self::MIME_TYPES[$extension]) && $this->matchesFileSignature($extension, $file->getContent()), 422, 'The file does not match an allowed PDF, DOCX, XLSX, PPTX, PNG or JPG format.');
            $encrypted = $this->encryption->encrypt($file->getContent());
            $path = 'archives/'.$code.'.enc';
            if (!$this->writeEncryptedFile($path, $encrypted['ciphertext'])) { throw new \RuntimeException('Unable to save encrypted archive.'); }
            $fileData = ['originalName' => basename($file->getClientOriginalName()), 'encryptedPath' => $path,
                'mimeType' => self::MIME_TYPES[$extension], 'fileSize' => $file->getSize(), 'checksum' => hash('sha256', $file->getContent()),
                'isEncrypted' => true, 'encryptionIv' => $encrypted['iv'], 'encryptionTag' => $encrypted['tag'], 'encryptionKeyId' => $encrypted['keyId'], 'copyAuthorized' => true];
            $data['title'] ??= mb_substr($fileData['originalName'], 0, 255);
        }
        $metadata = [
            'fileCode' => $code, 'title' => $data['title'], 'originalName' => $data['title'], 'description' => $data['description'] ?? null,
            'departmentId' => $unit->getKey(), 'collegeId' => $unit->collegeId, 'categoryId' => $category?->getKey(), 'ownershipVerified' => true,
            'uploadedByUserId' => $previous?->uploadedByUserId ?? $request->user()->getKey(), 'recordType' => $data['recordType'],
            'documentReference' => $previous?->documentReference ?? ($data['documentReference'] ?? null), 'physicalLocation' => $data['physicalLocation'] ?? null,
            'signatureRequired' => $data['recordType'] === 'physical-original', 'signatureStatus' => $data['recordType'] === 'physical-original' ? 'not_verified' : 'not_required',
            'visibility' => $previous ? ($previous->visibility ?: 'owner') : $data['visibility'],
            'accessUserIds' => $previous ? ($previous->accessUserIds ?? []) : $access->ids($data['accessUserIds'] ?? []),
            'downloadAllowed' => $previous ? $previous->downloadAllowed !== false : $request->boolean('downloadAllowed', true),
            'sharedAuditIds' => [], 'versionGroupId' => $previous ? ($previous->versionGroupId ?? $previous->getKey()) : new \MongoDB\BSON\ObjectId(),
            'versionNumber' => $previous ? ($previous->versionNumber ?: 1) + 1 : 1, 'previousVersionId' => $previous?->getKey(), 'qmsSchemaVersion' => 1,
        ];
        $metadata += app(\App\Services\QmsDocumentIdentity::class)->workingRevision($previous);
        if (!$previous && !empty($data['documentClass'])) { $metadata['documentClass'] = $data['documentClass']; }
        $metadata['repositoryArea'] = $previous ? $previous->repositoryArea : ($data['repositoryArea'] ?? null);
        $metadata['referenceKind'] = $previous ? $previous->referenceKind : ($data['referenceKind'] ?? null);
        if ($externalRegistration) {
            $metadata['revisionKind'] = \App\Services\QmsDocumentIdentity::REVISION_OFFICIAL;
            $metadata['revisionState'] = 'active';
            $metadata['effectiveFrom'] = $data['effectiveDate'];
            $metadata['sourceMetadata'] = ['documentCode' => $data['documentReference'], 'revision' => $data['sourceRevision'], 'effectiveDate' => $data['effectiveDate']];
            $metadata['externalReferenceRegistration'] = [
                'status' => 'atl_attested', 'source' => $data['source'], 'sourceRevision' => $data['sourceRevision'],
                'approvalAuthority' => $data['approvalAuthority'], 'approvalReference' => $data['approvalReference'],
                'approvalDate' => $data['approvalDate'], 'effectiveDate' => $data['effectiveDate'],
                'attestedByUserId' => (string) $registrant->getKey(), 'attestedAt' => now()->utc()->toIso8601String(),
                'checksum' => $fileData['checksum'],
            ];
        }
        try {
            $document = ArchiveDocument::create(array_merge($metadata, $fileData, $check ? ['referenceStandard' => $check->referenceStandard] : []));
            if ($check) {
                $links = ['linkedArchiveIds' => $document->getKey()];
                if ($immediateCorrection) { $links['immediateCorrectionArchiveIds'] = $document->getKey(); }
                $linked = $check->getConnection()->getMongoDB()->selectCollection($check->getTable())->updateOne(
                    \App\Services\CorrectiveActionWorkflow::evidenceWriteFilter($check),
                    ['$addToSet' => $links],
                    ['session' => $check->getConnection()->getSession()],
                );
                abort_unless($linked->getMatchedCount() === 1, 409, 'The finding is no longer open for corrective evidence.');
                if ((int) $request->user()->roleId === 3) {
                    Notification::create(['recipientUserId' => $check->auditorId, 'senderUserId' => $request->user()->getKey(),
                        'type' => 'evidence_uploaded', 'title' => 'Evidence uploaded',
                        'message' => "{$request->user()->fullName} uploaded evidence for {$check->checkCode}.",
                        'relatedCheckId' => $check->getKey(), 'isRead' => false]);
                }
            }
        }
        catch (Throwable $exception) {
            if ($path) { $this->deleteEncryptedFile($path); }
            if ((int) $exception->getCode() === 11000) { abort(409, 'This version already exists. Refresh before creating another version.'); }
            throw $exception;
        }
        $this->auditLogs->record($request, $externalRegistration ? 'Registered ATL-attested external QMS reference' : ($previous ? 'Created QMS document version' : 'Created QMS archive document'), 'archive_document', $document->getKey());
        return response()->json(['data' => $this->serialize($document)]
            + ($check ? ['message' => 'Corrective evidence attached.'] : []), 201);
    }

    private function findInScope(Request $request, string $id): ArchiveDocument
    {
        return $this->scopes->archives($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
    }

    private function authorizeCheckUpload(User $actor, ComplianceCheck $check, bool $immediateCorrection = false): void
    {
        abort_unless(\App\Services\CorrectiveActionWorkflow::acceptsEvidence($check, $immediateCorrection), 403,
            'Implementation evidence can be attached after action plan approval.');

        if ((int) $actor->roleId === 2) {
            abort_unless(
                (string) $check->auditorId === (string) $actor->getKey()
                    && $this->scopes->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId)),
                403,
            );

            return;
        }

        abort_unless(
            (int) $actor->roleId === 3
                && (string) $check->auditeeId === (string) $actor->getKey()
                && (string) $check->departmentId === (string) $actor->departmentId,
                // Uploads never grant cross-department access.
            403,
        );
    }

    private function decryptAndVerify(ArchiveDocument $archive): string
    {
        $ciphertext = $this->readEncryptedFile($archive->encryptedPath);
        if ($ciphertext === null) {
            abort(404, 'The encrypted archive file is missing.');
        }
        $plaintext = $this->encryption->decrypt(
            $ciphertext,
            $archive->encryptionIv,
            $archive->encryptionTag,
            $archive->encryptionKeyId,
        );
        if (! hash_equals($archive->checksum, hash('sha256', $plaintext))) {
            throw new \RuntimeException('Archive checksum verification failed.');
        }

        return $plaintext;
    }

    private function writeEncryptedFile(string $path, string $contents): bool
    {
        return app(\App\Services\ArchiveFileStorage::class)->writeEncryptedFile($path, $contents);
    }

    private function readEncryptedFile(string $path): ?string
    {
        return app(\App\Services\ArchiveFileStorage::class)->readEncryptedFile($path);
    }

    private function deleteEncryptedFile(string $path): void
    {
        app(\App\Services\ArchiveFileStorage::class)->deleteEncryptedFile($path);
    }

    private function serialize(ArchiveDocument $archive): array
    {
        if (request()->user()) { return app(\App\Services\QmsArchivePresenter::class)->document($archive, request()->user()); }
        $data = $archive->toArray();
        $data['_id'] = (string) $archive->getKey();
        unset($data['id'], $data['encryptedPath'], $data['encryptionIv'], $data['encryptionTag']);
        $data['departmentCode'] = Department::find($archive->departmentId)?->departmentCode;
        $data['uploadedBy'] = User::find($archive->uploadedByUserId)?->fullName;

        return $data;
    }

    private function matchesFileSignature(string $extension, string $contents): bool
    {
        return app(\App\Services\ArchiveFileStorage::class)->matchesFileSignature($extension, $contents);
    }
}
