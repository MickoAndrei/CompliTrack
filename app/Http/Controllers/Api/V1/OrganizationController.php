<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{Campus, College, Department, User};
use App\Services\{AuditLogService, OrganizationScope};
use App\Support\MongoId;
use Illuminate\Http\Request;

class OrganizationController extends Controller
{
    public function index(Request $request)
    {
        $scope = app(OrganizationScope::class);
        $super = (int) $request->user()->roleId === 0;
        $units = $super ? Department::query() : $scope->units()->whereIn('_id', $scope->values(array_merge(
            $scope->membershipIds($request->user()), $scope->administrativeIds($request->user()),
            $request->user()->assignedDepartmentIds ?? [])));
        $units = $units->get();
        $colleges = $super ? College::query() : $scope->colleges()->whereIn('_id', $scope->values($units->pluck('collegeId')->all()));
        $colleges = $colleges->get();
        $campuses = $super ? Campus::query() : Campus::whereIn('_id', $scope->values($colleges->pluck('campusId')->merge($units->pluck('campusId'))->all()));
        return response()->json(['university' => ['key' => config('organization.universityKey'), 'name' => config('organization.universityName')],
            'campuses' => $campuses->get(), 'colleges' => $colleges, 'units' => $units,
            'canManage' => $super, 'notice' => 'University-wide capability; pilot evaluation is limited to USTP Claveria CET.'])->header('Cache-Control', 'no-store');
    }

    public function search(Request $request)
    {
        $data = $request->validate(['level' => 'required|in:campus,college,unit', 'search' => 'nullable|string|max:100',
            'parentId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i', 'parentLevel' => 'nullable|in:campus,college']);
        $level = $data['level'];
        $query = match ($level) { 'campus' => Campus::where('isActive', true), 'college' => College::where('isActive', true), default => Department::where('isActive', true) };
        $nameField = match ($level) { 'campus' => 'campusName', 'college' => 'collegeName', default => 'departmentName' };
        if (filled($data['search'] ?? null)) { $query->where($nameField, 'regex', '/'.preg_quote(trim($data['search']), '/').'/i'); }
        if (!empty($data['parentId'])) {
            $field = $level === 'college' || ($data['parentLevel'] ?? '') === 'campus' ? 'campusId' : 'collegeId';
            $query->whereIn($field, app(OrganizationScope::class)->values([$data['parentId']]));
        }
        $rows = $query->orderBy($nameField)->limit(20)->get([$nameField, 'campusId', 'collegeId', 'unitType']);
        return response()->json(['data' => $rows->map(fn ($row) => ['id' => (string) $row->getKey(), 'name' => $row->$nameField,
            'campusId' => $row->campusId ? (string) $row->campusId : null,
            'collegeId' => $row->collegeId ? (string) $row->collegeId : null, 'unitType' => $row->unitType])->values()])->header('Cache-Control', 'no-store');
    }

    public function impact(Request $request, string $level, string $id)
    {
        $class = match ($level) { 'campus' => Campus::class, 'college' => College::class, 'unit' => Department::class, default => abort(404) };
        $record = $class::findOrFail(MongoId::parse($id));
        return response()->json(['data' => app(\App\Services\OrganizationImpact::class)->inspect($level, $record)])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 0, 403);
        $data = $request->validate(['level' => 'required|in:campus,college,unit', 'name' => 'required|string|max:255',
            'code' => 'required|string|max:50', 'parentId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'kind' => 'nullable|in:college,administrative_office,academic_department,college_office,office,organizational_unit',
            'parentLevel' => 'nullable|in:campus,college']);
        $code = strtoupper(trim($data['code'])); $name = trim($data['name']);
        abort_if($name === '' || $code === '', 422);
        $common = ['isActive' => true, 'universityKey' => config('organization.universityKey')];
        if ($data['level'] === 'campus') {
            abort_if(Campus::where('campusKey', mb_strtolower($code))->exists(), 422, 'Campus code already exists.');
            $record = Campus::create($common + ['registryKey' => 'campus:'.mb_strtolower($code), 'campusKey' => mb_strtolower($code), 'campusName' => $name]);
        } elseif ($data['level'] === 'college') {
            $parent = Campus::where('isActive', true)->findOrFail(MongoId::parse($data['parentId'] ?? ''));
            abort_if(College::whereIn('campusId', app(OrganizationScope::class)->values([$parent->getKey()]))->where('collegeCode', $code)->exists(), 422, 'Organization code already exists in this campus.');
            abort_unless(in_array($data['kind'] ?? 'college', ['college', 'administrative_office'], true), 422);
            $record = College::create($common + ['registryKey' => 'college:'.$parent->getKey().':'.$code, 'collegeCode' => $code, 'collegeName' => $name,
                'campusId' => MongoId::parse((string) $parent->getKey()), 'campusName' => $parent->campusName,
                'organizationType' => $data['kind'] ?? 'college', 'pilotEnabled' => false]);
        } else {
            $parentIsCampus = ($data['parentLevel'] ?? 'college') === 'campus';
            abort_if($parentIsCampus && ($data['kind'] ?? null) !== 'office', 422, 'Only an office can be directly associated with a campus.');
            $parent = ($parentIsCampus ? Campus::query() : College::query())->where('isActive', true)->findOrFail(MongoId::parse($data['parentId'] ?? ''));
            abort_if(Department::where('departmentCode', $code)->exists(), 422, 'Unit code already exists.');
            abort_unless(in_array($data['kind'] ?? 'organizational_unit', ['academic_department', 'college_office', 'office', 'organizational_unit'], true), 422);
            $record = Department::create($common + ['registryKey' => 'unit:'.$code, 'departmentCode' => $code, 'departmentName' => $name,
                'collegeId' => $parentIsCampus ? null : MongoId::parse((string) $parent->getKey()), 'collegeName' => $parentIsCampus ? null : $parent->collegeCode,
                'campusId' => $parentIsCampus ? MongoId::parse((string) $parent->getKey()) : $parent->campusId, 'campusName' => $parent->campusName,
                'unitType' => $data['kind'] ?? 'organizational_unit', 'ownershipVerified' => true]);
        }
        app(AuditLogService::class)->record($request, 'Registered organization', $data['level'], $record->getKey());
        return response()->json(['data' => $record], 201);
    }

    public function update(Request $request, string $level, string $id)
    {
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 0, 403);
        $class = match ($level) { 'campus' => Campus::class, 'college' => College::class, 'unit' => Department::class, default => abort(404) };
        $record = $class::findOrFail(MongoId::parse($id));
        $data = $request->validate(['name' => 'sometimes|required|string|max:255', 'isActive' => 'sometimes|boolean',
            'pilotEnabled' => 'sometimes|boolean', 'clusterId' => 'sometimes|nullable|string|in:'.implode(',', array_keys(config('qms.clusters', [])))]);
        abort_if(array_key_exists('pilotEnabled', $data) && $level !== 'college', 422);
        abort_if(array_key_exists('clusterId', $data) && $level !== 'college', 422);
        foreach (['isActive', 'pilotEnabled'] as $field) { if (array_key_exists($field, $data)) { $data[$field] = (bool) $data[$field]; } }
        if ((array_key_exists('isActive', $data) && !$data['isActive'] && $record->isActive)
            || ($level === 'college' && array_key_exists('pilotEnabled', $data) && !$data['pilotEnabled'] && $record->pilotEnabled !== false)) {
            $impact = app(\App\Services\OrganizationImpact::class)->inspect($level, $record);
            if (\App\Services\OrganizationImpact::blocksDeactivation($impact)) {
                return response()->json(['message' => 'This organization has dependent accounts or active child organizations. Resolve those dependencies before disabling it.', 'impact' => $impact], 422);
            }
        }
        if (isset($data['name'])) {
            $field = match ($level) { 'campus' => 'campusName', 'college' => 'collegeName', 'unit' => 'departmentName' };
            $record->$field = trim($data['name']); unset($data['name']);
        }
        // Parent IDs and codes remain stable, preserving all historical references.
        $record->forceFill($data)->save();
        app(AuditLogService::class)->record($request, 'Updated organization configuration', $level, $record->getKey());
        return response()->json(['data' => $record->fresh()]);
    }

    public function scopes(Request $request, string $id)
    {
        abort_unless($request->user()->isActive && (int) $request->user()->roleId === 0, 403);
        $user = User::findOrFail(MongoId::parse($id));
        abort_unless((int) $user->roleId === 1, 422, 'Administrative scope requires an Admin role.');
        $data = $request->validate(['administrativeScopes' => 'present|array|max:100',
            'administrativeScopes.*.level' => 'required|in:university,campus,college,unit',
            'administrativeScopes.*.organizationId' => 'required|string']);
        $user->administrativeScopes = app(OrganizationScope::class)->normalizeAdministrativeScopes($data['administrativeScopes']); $user->save();
        app(AuditLogService::class)->record($request, 'Updated administrative organizational scope', 'user', $user->getKey());
        return response()->json(['administrativeScopes' => $user->administrativeScopes]);
    }
}
