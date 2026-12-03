<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\RoleScopeService;
use App\Support\MongoId;
use Illuminate\Http\Request;

class DepartmentController extends Controller
{
    public function __construct(
        private readonly RoleScopeService $scopes,
        private readonly AuditLogService $auditLogs,
    ) {
    }

    public function organizationSummary(Request $request)
    {
        abort_unless((int) $request->user()->roleId === 0, 403);
        return response()->json(['users' => User::where('isActive', true)
            ->get(['fullName', 'departmentId', 'archiveResponsibility', 'archiveUnitIds', 'archiveCollegeIds'])
            ->map(fn ($user) => ['name' => $user->fullName,
                'departmentId' => $user->departmentId ? (string) $user->departmentId : null,
                'responsibility' => $user->archiveResponsibility ?: 'faculty_staff',
                'unitIds' => array_map('strval', $user->archiveUnitIds ?? []),
                'collegeIds' => array_map('strval', $user->archiveCollegeIds ?? [])])]);
    }

    public function index(Request $request)
    {
        $sort = $request->validate([
            'sortBy' => 'sometimes|in:departmentName,departmentCode,campusName,collegeName',
            'sortDirection' => 'sometimes|in:asc,desc',
            'status' => 'sometimes|in:active,inactive',
        ]);
        $query = $this->scopes->departments($request->user());
        if ($request->filled('campusName')) {
            $query->where('campusName', $request->query('campusName'));
        }
        if ($request->filled('status')) {
            $query->where('isActive', $request->query('status') === 'active');
        }
        if ($request->filled('search')) {
            $search = '/'.preg_quote(trim((string) $request->query('search')), '/').'/i';
            $query->where(function ($query) use ($search) {
                $query->where('departmentName', 'regex', $search)
                    ->orWhere('departmentCode', 'regex', $search);
            });
        }

        $summary = $request->boolean('includeSummary') ? [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('isActive', true)->count(),
            'inactive' => (clone $query)->where('isActive', false)->count(),
        ] : null;
        $page = $query->orderBy($sort['sortBy'] ?? 'departmentName', $sort['sortDirection'] ?? 'asc')->orderBy('_id')
            ->paginate(min(max((int) $request->query('perPage', 20), 1), 100), total: $summary['total'] ?? null);

        return response()->json([
            'data' => collect($page->items())->map(fn (Department $department) => $this->serialize($department)),
            ...($summary !== null ? ['summary' => $summary] : []),
            'meta' => [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => $page->lastPage(),
            ],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'departmentCode' => ['required', 'string', 'max:30'],
            'departmentName' => ['required', 'string', 'max:255'],
            'collegeName' => ['nullable', 'string', 'max:100'],
            'collegeId' => ['sometimes', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'campusName' => ['required', 'string', 'max:100'],
        ]);
        $college = $this->resolveCollege($data);
        abort_if(Department::where('departmentCode', $data['departmentCode'])->exists(), 422, 'The department code has already been taken.');
        abort_if(Department::whereIn('collegeId', app(\App\Services\OrganizationScope::class)->values([$college->getKey()]))->where('departmentName', $data['departmentName'])->exists(), 422, 'This unit already exists.');
        $data = array_merge($data, ['collegeId' => $college->getKey(), 'collegeName' => $college->collegeCode,
            'campusId' => $college->campusId, 'campusName' => $college->campusName,
            'unitType' => 'academic_department', 'ownershipVerified' => true]);

        $department = Department::create($data + [
            'isActive' => true,
            'headUserId' => null,
        ]);
        $this->auditLogs->record($request, 'Created department', 'department', $department->getKey());

        return response()->json(['data' => $this->serialize($department)], 201);
    }

    public function show(Request $request, string $id)
    {
        $department = $this->scopes->departments($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();

        return response()->json(['data' => $this->serialize($department)]);
    }

    public function update(Request $request, string $id)
    {
        $department = $this->scopes->departments($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
        $data = $request->validate([
            'departmentName' => ['sometimes', 'required', 'string', 'max:255'],
            'collegeName' => ['sometimes', 'nullable', 'string', 'max:100'],
            'campusName' => ['sometimes', 'required', 'string', 'max:100'],
            'headUserId' => ['sometimes', 'nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'isActive' => ['sometimes', 'boolean'],
        ]);

        abort_if(Department::whereIn('collegeId', app(\App\Services\OrganizationScope::class)->values([$department->collegeId]))
            ->where('departmentName', $data['departmentName'] ?? $department->departmentName)
            ->where('_id', '!=', $department->getKey())->exists(), 422, 'This unit already exists.');
        if ($department->ownershipVerified) {
            abort_if(isset($data['departmentName']) && $data['departmentName'] !== $department->departmentName
                || array_key_exists('collegeName', $data) && $data['collegeName'] !== $department->collegeName
                || isset($data['campusName']) && $data['campusName'] !== $department->campusName, 422, 'Verified organizational ownership cannot be changed through a department rename.');
        }
        if (!empty($data['headUserId'])) {
            $head = User::where('_id', MongoId::parse($data['headUserId'], 'headUserId'))
                ->where('departmentId', $department->getKey())
                ->whereIn('roleId', [2, 3])
                ->exists();
            if (!$head) {
                return response()->json([
                    'message' => 'The department head must be an auditor or auditee assigned to this department.',
                ], 422);
            }
        }
        if (array_key_exists('isActive', $data) && !$data['isActive'] && $department->isActive) { $this->guardOrganizationDeactivation($department); }
        $department->fill($data)->save();
        $this->auditLogs->record($request, 'Updated department', 'department', $department->getKey());

        return response()->json(['data' => $this->serialize($department->fresh())]);
    }

    public function destroy(Request $request, string $id)
    {
        $department = $this->scopes->departments($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
        if ($department->isActive) { $this->guardOrganizationDeactivation($department); }
        $department->isActive = false;
        $department->save();
        // Organizational availability never disables an identity with independent responsibilities.
        $this->auditLogs->record($request, 'Deactivated department', 'department', $department->getKey());

        return response()->json(['message' => 'Department deactivated.']);
    }

    public function reactivate(Request $request, string $id)
    {
        $department = $this->scopes->departments($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
        $department->isActive = true;
        $department->save();
        $this->auditLogs->record($request, 'Reactivated department', 'department', $department->getKey());

        return response()->json(['message' => 'Department reactivated.']);
    }

    private function guardOrganizationDeactivation(Department $department): void
    {
        $impact = app(\App\Services\OrganizationImpact::class)->inspect('unit', $department);
        if (\App\Services\OrganizationImpact::blocksDeactivation($impact)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'isActive' => 'This unit has dependent accounts or organizations. Resolve those dependencies before deactivating it.',
            ]);
        }
    }

    private function serialize(Department $department): array
    {
        $data = $department->toArray();
        $data['_id'] = (string) $department->getKey();
        unset($data['id']);

        return $data;
    }

    private function resolveCollege(array $data): \App\Models\College
    {
        $query = \App\Models\College::where('isActive', true);
        if (!empty($data['collegeId'])) { return $query->findOrFail(MongoId::parse($data['collegeId'])); }
        $normalize = fn ($label) => mb_strtolower(trim(preg_replace('/\\s+campus$/i', '', preg_replace('/^ustp\\s+/i', '', (string) $label))));
        $matches = $query->get()->filter(fn ($college) => in_array($data['collegeName'] ?? '', [$college->collegeCode, $college->collegeName], true)
            && $normalize($data['campusName'] ?? '') === $normalize($college->campusName));
        if ($matches->count() !== 1) {
            throw \Illuminate\Validation\ValidationException::withMessages(['collegeName' => 'Select a configured campus and college or administrative office from the organizational registry.']);
        }
        return $matches->first();
    }
}
