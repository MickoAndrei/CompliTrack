<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{Campus, College, Department, IqaCluster, User};
use App\Services\{AuditLogService, OrganizationScope};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class OrganizationController extends Controller
{
    public function index(Request $request)
    {
        $scope = app(OrganizationScope::class);
        $super = (int) $request->user()->roleId === 0;
        $units = $super ? Department::query() : $scope->units()->whereIn('_id', $scope->values(array_merge(
            $scope->membershipIds($request->user()), $scope->administrativeIds($request->user()),
            (int) $request->user()->roleId === 2 ? app(\App\Services\QmsRepositoryPolicy::class)->auditorUnitIds($request->user()) : ($request->user()->assignedDepartmentIds ?? []))));
        $units = $units->get();
        $colleges = $super ? College::query() : $scope->colleges()->whereIn('_id', $scope->values($units->pluck('collegeId')->all()));
        $colleges = $colleges->get();
        $campuses = $super ? Campus::query() : Campus::whereIn('_id', $scope->values($colleges->pluck('campusId')->merge($units->pluck('campusId'))->all()));
        return response()->json(['university' => ['key' => config('organization.universityKey'), 'name' => config('organization.universityName')],
            'campuses' => $campuses->get()->map(fn ($r) => $r->toArray() + ['iqaCluster' => app(\App\Services\IqaClusterRegistry::class)->context('campus', $r)]),
            'colleges' => $colleges->map(fn ($r) => $r->toArray() + ['iqaCluster' => app(\App\Services\IqaClusterRegistry::class)->context('college', $r)]),
            'units' => $units->map(fn ($r) => $r->toArray() + ['iqaCluster' => app(\App\Services\IqaClusterRegistry::class)->context('unit', $r)]),
            'clusters' => $super ? IqaCluster::orderBy('name')->get() : [],
            'canManage' => $super, 'governanceEnforced' => (bool) config('organization.institutionalGovernanceEnabled'),
            'notice' => 'Manage registered organizations and their current cluster assignments.'])->header('Cache-Control', 'no-store');
    }

    public function search(Request $request)
    {
        $data = $request->validate(['level' => 'required|in:cluster,campus,college,unit', 'search' => 'nullable|string|max:100',
            'parentId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i', 'parentLevel' => 'nullable|in:campus,college',
            'campusMode' => 'nullable|in:satellite,college_parent']);
        $level = $data['level'];
        $query = match ($level) { 'cluster' => IqaCluster::where('isActive', true), 'campus' => Campus::where('isActive', true), 'college' => College::where('isActive', true), default => Department::where('isActive', true) };
        $nameField = match ($level) { 'cluster' => 'name', 'campus' => 'campusName', 'college' => 'collegeName', default => 'departmentName' };
        if ($level === 'campus' && ($data['campusMode'] ?? null) === 'satellite') $query->where('campusType', 'satellite');
        if ($level === 'campus' && ($data['campusMode'] ?? null) === 'college_parent') $query->where('campusType', '!=', 'satellite');
        if (filled($data['search'] ?? null)) { $query->where($nameField, 'regex', '/'.preg_quote(trim($data['search']), '/').'/i'); }
        if (!empty($data['parentId'])) {
            $field = $level === 'college' || ($data['parentLevel'] ?? '') === 'campus' ? 'campusId' : 'collegeId';
            $query->whereIn($field, app(OrganizationScope::class)->values([$data['parentId']]));
        }
        $rows = $query->orderBy($nameField)->limit(20)->get([$nameField, 'campusId', 'collegeId', 'unitType', 'campusType']);
        return response()->json(['data' => $rows->map(fn ($row) => ['id' => (string) $row->getKey(), 'name' => $row->$nameField,
            'campusId' => $row->campusId ? (string) $row->campusId : null,
            'collegeId' => $row->collegeId ? (string) $row->collegeId : null, 'unitType' => $row->unitType, 'campusType' => $row->campusType])->values()])->header('Cache-Control', 'no-store');
    }

    public function impact(Request $request, string $level, string $id)
    {
        $class = match ($level) { 'cluster' => IqaCluster::class, 'campus' => Campus::class, 'college' => College::class, 'unit' => Department::class, default => abort(404) };
        $record = $class::findOrFail(MongoId::parse($id));
        $impact = config('organization.institutionalGovernanceEnabled')
            ? app(\App\Services\IqaClusterRegistry::class)->impact($level, $record)
            : app(\App\Services\OrganizationImpact::class)->inspect($level, $record);
        return response()->json(['data' => $impact])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request)
    {
        if (!config('organization.institutionalGovernanceEnabled')) {
            $request->replace($request->except(['sourceReference', 'effectiveDate', 'expirationDate', 'justification', 'membershipReviewToken', 'pilotEnabled']));
        }
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 0, 403);
        $data = $request->validate(['level' => 'required|in:cluster,campus,college,unit', 'name' => 'required|string|max:255',
            'code' => 'required|string|max:50', 'parentId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'campusType' => 'required_if:level,campus|nullable|in:main,major,satellite',
            'kind' => 'nullable|in:college,administrative_office,department_office,academic_department,college_office,office,system_office,organizational_unit',
            'parentLevel' => 'nullable|in:university,campus,college',
            'description' => 'nullable|string|max:3000', 'sourceReference' => 'nullable|string|max:1000',
            'clusterId' => 'sometimes|nullable|string|regex:/^[a-f0-9]{24}$/i',
            'effectiveDate' => 'nullable|date_format:Y-m-d', 'expirationDate' => 'nullable|date_format:Y-m-d',
            'justification' => 'nullable|string|min:10|max:1000', 'verificationStatus' => 'prohibited', 'verifiedBy' => 'prohibited']);
        $code = strtoupper(trim($data['code'])); $name = trim($data['name']);
        abort_if($name === '' || $code === '', 422);
        if ($data['level'] === 'unit') {
            abort_unless(in_array($data['parentLevel'] ?? 'college', ['campus', 'college'], true), 422, 'Select a college or satellite campus.');
            abort_if(($data['parentLevel'] ?? 'college') === 'campus' && ($data['kind'] ?? '') === 'college_office', 422, 'Choose a department or campus office.');
        }
        try {
        return DB::connection('mongodb')->transaction(function () use ($request, $data, $code, $name) {
            $common = ['isActive' => true, 'universityKey' => config('organization.universityKey')];
            if ($data['level'] === 'cluster') {
                if (config('organization.institutionalGovernanceEnabled')) {
                    abort_unless(filled($data['sourceReference'] ?? null), 422, 'Record the institutional source reference.');
                }
                // Native MongoDB _id uniqueness also protects concurrent registrations of the same immutable code.
                $clusterKey = new \MongoDB\BSON\ObjectId(substr(hash('sha256', 'iqa-cluster:'.$code), 0, 24));
                abort_if(IqaCluster::find($clusterKey) || IqaCluster::where('code', $code)->exists(), 422, 'Cluster code already exists.');
                $record = new IqaCluster($common + ['code' => $code, 'name' => $name, 'description' => $data['description'] ?? '', 'sourceReference' => trim($data['sourceReference'] ?? ''), 'verificationStatus' => 'unverified']);
                $record->setAttribute('_id', $clusterKey); $record->save();
            } elseif ($data['level'] === 'campus') {
                abort_if(Campus::where('campusKey', mb_strtolower($code))->exists(), 422, 'Campus code already exists.');
                $record = Campus::create($common + ['registryKey' => 'campus:'.mb_strtolower($code), 'campusKey' => mb_strtolower($code), 'campusName' => $name, 'campusType' => $data['campusType']]);
            } elseif ($data['level'] === 'college') {
                $parent = Campus::where('isActive', true)->findOrFail(MongoId::parse($data['parentId'] ?? ''));
                abort_if($parent->campusType === 'satellite', 422, 'Satellite campuses do not have colleges. Add departments or offices directly under the campus.');
                abort_if(College::whereIn('campusId', app(OrganizationScope::class)->values([$parent->getKey()]))->where('collegeCode', $code)->exists(), 422, 'Organization code already exists in this campus.');
                abort_unless(in_array($data['kind'] ?? 'college', ['college', 'administrative_office', 'department_office'], true), 422);
                $record = College::create($common + ['registryKey' => 'college:'.$parent->getKey().':'.$code, 'collegeCode' => $code, 'collegeName' => $name,
                    'campusId' => MongoId::parse((string) $parent->getKey()), 'campusName' => $parent->campusName,
                    'organizationType' => $data['kind'] ?? 'college', 'pilotEnabled' => false]);
            } else {
                $campusParent = ($data['parentLevel'] ?? 'college') === 'campus';
                abort_unless(in_array($data['parentLevel'] ?? 'college', ['campus', 'college'], true), 422, 'Select a college or satellite campus.');
                $parent = $campusParent ? Campus::where('isActive', true)->findOrFail(MongoId::parse($data['parentId'] ?? ''))
                    : College::where('isActive', true)->findOrFail(MongoId::parse($data['parentId'] ?? ''));
                if ($campusParent) abort_unless($parent->campusType === 'satellite', 422, 'Only satellite campuses can directly contain departments or offices.');
                abort_if(Department::where('departmentCode', $code)->exists(), 422, 'Unit code already exists.');
                $siblings = Department::whereIn($campusParent ? 'campusId' : 'collegeId', app(OrganizationScope::class)->values([$parent->getKey()]));
                if ($campusParent) $siblings->whereNull('collegeId');
                abort_if($siblings->where('departmentName', $name)->exists(), 422, 'This unit already exists under the selected parent.');
                abort_unless(in_array($data['kind'] ?? 'organizational_unit', ['academic_department', 'college_office', 'office', 'organizational_unit'], true), 422);
                if ($campusParent) abort_unless(in_array($data['kind'] ?? 'organizational_unit', ['academic_department', 'office', 'organizational_unit'], true), 422, 'Choose a department or campus office.');
                $record = Department::create($common + ['registryKey' => 'unit:'.$code, 'departmentCode' => $code, 'departmentName' => $name,
                    'collegeId' => $campusParent ? null : MongoId::parse((string) $parent->getKey()), 'collegeName' => $campusParent ? null : $parent->collegeCode,
                    'campusId' => $campusParent ? $parent->getKey() : $parent->campusId, 'campusName' => $parent->campusName,
                    'unitType' => $data['kind'] ?? 'organizational_unit', 'ownershipVerified' => true]);
            }
            if (array_key_exists('clusterId', $data)) {
                app(\App\Services\IqaClusterRegistry::class)->record($data['level'], $record, $data, $request->user(), true);
            }
            app(AuditLogService::class)->record($request, 'Registered organization', $data['level'] === 'unit' ? 'department' : $data['level'], $record->getKey());
            return response()->json(['data' => $record], 201);
        });
        } catch (\Throwable $error) {
            if ($data['level'] === 'cluster' && ((int) $error->getCode() === 11000 || str_contains($error->getMessage(), 'E11000'))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['code'=>'Cluster code already exists.']);
            }
            throw $error;
        }
    }

    public function update(Request $request, string $level, string $id)
    {
        if (!config('organization.institutionalGovernanceEnabled')) {
            $request->replace($request->except(['sourceReference', 'effectiveDate', 'expirationDate', 'justification', 'membershipReviewToken', 'pilotEnabled']));
        }
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 0, 403);
        $class = match ($level) { 'cluster' => IqaCluster::class, 'campus' => Campus::class, 'college' => College::class, 'unit' => Department::class, default => abort(404) };
        $record = $class::findOrFail(MongoId::parse($id));
        return DB::connection('mongodb')->transaction(function () use ($request, $level, $record) {
        $data = $request->validate(['name' => 'sometimes|required|string|max:255', 'isActive' => 'sometimes|boolean',
            'campusType' => 'sometimes|required|in:main,major,satellite',
            'pilotEnabled' => 'sometimes|boolean', 'clusterId' => 'sometimes|nullable|string|regex:/^[a-f0-9]{24}$/i',
            'description' => 'sometimes|nullable|string|max:3000', 'sourceReference' => 'sometimes|nullable|string|max:1000',
            'effectiveDate' => 'nullable|date_format:Y-m-d', 'expirationDate' => 'nullable|date_format:Y-m-d',
            'justification' => 'nullable|string|min:10|max:1000', 'membershipReviewToken' => 'nullable|string',
            'verificationStatus' => 'prohibited', 'verifiedBy' => 'prohibited', 'iqaMembershipId' => 'prohibited']);
        abort_if(array_key_exists('pilotEnabled', $data) && $level !== 'college', 422);
        abort_if(array_key_exists('campusType', $data) && $level !== 'campus', 422);
        if ($level === 'campus' && isset($data['campusType']) && $data['campusType'] !== $record->campusType) {
            $ids = app(OrganizationScope::class)->values([$record->getKey()]);
            abort_if($data['campusType'] === 'satellite' && College::whereIn('campusId', $ids)->exists(), 422, 'Move or remove this campus’s colleges before changing it to Satellite Campus.');
            abort_if($data['campusType'] !== 'satellite' && Department::whereIn('campusId', $ids)->whereNull('collegeId')->exists(), 422, 'Move or remove directly attached departments and offices before changing this campus type.');
        }
        $membershipData = array_key_exists('clusterId', $data) ? $data : null;
        if ($level !== 'cluster') { foreach (['clusterId','sourceReference','effectiveDate','expirationDate','justification','membershipReviewToken'] as $key) { unset($data[$key]); } }
        else { unset($data['effectiveDate'], $data['expirationDate'], $data['justification'], $data['membershipReviewToken']); }
        foreach (['isActive', 'pilotEnabled'] as $field) { if (array_key_exists($field, $data)) { $data[$field] = (bool) $data[$field]; } }
        if ((array_key_exists('isActive', $data) && !$data['isActive'] && $record->isActive)
            || ($level === 'college' && array_key_exists('pilotEnabled', $data) && !$data['pilotEnabled'] && $record->pilotEnabled !== false)) {
            $impact = app(\App\Services\OrganizationImpact::class)->inspect($level, $record);
            if (\App\Services\OrganizationImpact::blocksDeactivation($impact)) {
                return response()->json(['message' => 'This organization has dependent accounts or active child organizations. Resolve those dependencies before disabling it.', 'impact' => $impact], 422);
            }
        }
        if (isset($data['name'])) {
            $name = trim($data['name']);
            abort_if($name === '', 422, 'An organization name is required.');
            if ($level === 'unit') {
                $parentField = $record->collegeId ? 'collegeId' : 'campusId';
                $siblings = Department::whereIn($parentField, app(OrganizationScope::class)->values([$record->$parentField]));
                if (!$record->collegeId) { $siblings->whereNull('collegeId'); }
                abort_if($siblings->where('departmentName', $name)->where('_id', '!=', $record->getKey())->exists(), 422, 'This unit already exists under the selected parent.');
            }
            $field = match ($level) { 'cluster' => 'name', 'campus' => 'campusName', 'college' => 'collegeName', 'unit' => 'departmentName' };
            $record->$field = $name; unset($data['name']);
        }
        if ($membershipData) { app(\App\Services\IqaClusterRegistry::class)->record($level, $record, $membershipData, $request->user()); }
        // Parent IDs and codes remain stable, preserving all historical references.
        $record->forceFill($data)->save();
        app(AuditLogService::class)->record($request, 'Updated organization configuration', $level === 'unit' ? 'department' : $level, $record->getKey());
        return response()->json(['data' => $record->fresh()]);
        });
    }

    public function scopes(Request $request, string $id)
    {
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 0, 403);
        $user = User::findOrFail(MongoId::parse($id));
        abort_unless((int) $user->roleId === 1, 422, 'Administrative scope requires an Admin role.');
        $data = $request->validate(['administrativeScopes' => 'present|array|max:100',
            'administrativeScopes.*.level' => 'required|in:university,campus,college,unit',
            'administrativeScopes.*.organizationId' => 'required|string']);
        abort_if($data['administrativeScopes'] !== [] && $user->archiveResponsibility === 'cluster_administrator', 422,
            'Administrative access for a Cluster Administrator comes from the assigned IQA cluster.');
        $user->administrativeScopes = app(OrganizationScope::class)->normalizeAdministrativeScopes($data['administrativeScopes']); $user->save();
        app(AuditLogService::class)->record($request, 'Updated administrative organizational scope', 'user', $user->getKey());
        return response()->json(['administrativeScopes' => $user->administrativeScopes]);
    }
}
