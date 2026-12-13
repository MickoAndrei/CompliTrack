<?php

namespace App\Services;

use App\Models\{AuditLog, Campus, College, Department, Role, User};
use App\Support\MongoId;
use App\Support\AuditLogFields;

class UserManagementPresenter
{
    public function summary(): array
    {
        $rows = User::raw(fn ($collection) => $collection->aggregate([
            ['$group' => ['_id' => null, 'total' => ['$sum' => 1],
                'active' => ['$sum' => ['$cond' => [['$eq' => ['$isActive', true]], 1, 0]]],
                'auditors' => ['$sum' => ['$cond' => [['$eq' => ['$roleId', 2]], 1, 0]]],
                'auditees' => ['$sum' => ['$cond' => [['$eq' => ['$roleId', 3]], 1, 0]]]]],
        ])->toArray());
        $row = $rows[0] ?? [];

        return ['total' => (int) ($row['total'] ?? 0), 'active' => (int) ($row['active'] ?? 0),
            'auditors' => (int) ($row['auditors'] ?? 0), 'auditees' => (int) ($row['auditees'] ?? 0)];
    }

    public function options(): array
    {
        $auditableIds = app(AuditAssignment::class)->units()->map(fn ($unit) => (string) $unit->getKey())->all();
        return [
            'governanceEnforced' => (bool) config('organization.institutionalGovernanceEnabled'),
            'departments' => Department::orderBy('departmentName')->get(['departmentName', 'departmentCode', 'collegeName', 'unitType', 'collegeId', 'campusId', 'ownershipVerified', 'isActive'])
                ->map(fn ($unit) => ['_id' => (string) $unit->getKey(), 'name' => $unit->departmentName, 'code' => $unit->departmentCode,
                    'unitType' => $unit->unitType, 'collegeId' => (string) $unit->collegeId, 'campusId' => (string) $unit->campusId, 'verified' => (bool) $unit->ownershipVerified, 'active' => (bool) $unit->isActive,
                    'auditEligible' => in_array((string) $unit->getKey(), $auditableIds, true),
                    'authorizedCet' => $unit->unitType === 'academic_department' && (!config('organization.institutionalGovernanceEnabled') || $unit->ownershipVerified) && $unit->isActive
                        && in_array((string) $unit->getKey(), $auditableIds, true)])->values()->all(),
            'campuses' => Campus::where('isActive', true)->orderBy('campusName')->get()->map(fn ($campus) => ['_id' => (string) $campus->getKey(), 'name' => $campus->campusName])->all(),
            'colleges' => app(OrganizationScope::class)->colleges()->get()->map(fn ($college) => [
                '_id' => (string) $college->getKey(), 'name' => $college->collegeName, 'code' => $college->collegeCode, 'campusId' => (string) $college->campusId])->all(),
            'university' => ['key'=>config('organization.universityKey'),'name'=>config('organization.universityName')],
            'responsibilities' => config('qms.responsibilities'),
            'clusters' => app(IqaClusterRegistry::class)->options(),
        ];
    }

    /** Restrict account activity before fetching records, including legacy records. */
    public function technicalAccountActivityQuery(array $values)
    {
        return AuditLog::query()->whereRaw(AuditLogFields::technicalFilter())
            ->whereIn('entityType', ['user', 'authentication'])
            ->where(fn ($q) => $q->whereIn('userId', $values)
                ->orWhere(fn ($q) => $q->where('entityType', 'user')->whereIn('entityId', $values)));
    }

    public function details(User $user): array
    {
        $id = MongoId::parse((string) $user->getKey());
        $values = [$id, (string) $id];
        $role = (int) $user->roleId;
        $administrativeUnits = $role === 1 ? app(OrganizationScope::class)->administrativeIds($user) : [];
        $preparation = [
            'activeAccount' => (bool) $user->isActive,
            'adminRole' => $role === 1,
            'resolvedUnitCount' => count($administrativeUnits),
            'currentPolicyAllows' => app(AuditPlanPermissions::class)->canPrepare($user, $administrativeUnits),
            'scopeStatus' => app(AuditPlanPermissions::class)->preparationScopeStatus($user, $administrativeUnits),
            'designationVerification' => config('organization.institutionalGovernanceEnabled') ? 'not implemented' : 'Deferred — Pending Institutional Validation',
            'workingDocument' => 'not checked',
        ];
        $activity = $this->technicalAccountActivityQuery($values)
            ->orderBy('createdAt', 'desc')->limit(20)->get(['action', 'entityType', 'userName', 'createdAt']);
        return [
            'auditPlanPreparation' => $preparation,
            'iqaDesignations' => \App\Models\DesignationReference::where('personId', (string) $user->getKey())->orderBy('createdAt', 'desc')->limit(100)->get()->map(fn ($r) => $r->toArray() + ['clusterName' => app(IqaClusterRegistry::class)->label($r->clusterId)])->values(),
            'homeAffiliation' => $user->departmentId ? Department::find($user->departmentId)?->departmentName : null,
            'scope' => [
                'primaryRole' => ['Super Admin', 'Admin / Audit Team Leader', 'Auditor', 'Auditee'][$role],
                'rolePermissions' => Role::where('roleId', $role)->first()?->permissions ?? [],
                'policy' => match ($role) {
                    0 => 'System administration and user management. Super Admin cannot perform auditor checklist actions.',
                    1 => 'Assigned organizational account and unit management; review only audits assigned to this Admin as Audit Team Leader.',
                    2 => 'Only explicitly assigned audits and their permitted evidence. Department membership alone grants no access to unassigned audits.',
                    3 => 'Own compliance records, addressed evidence requests, and archives permitted by explicit organizational scope and document visibility.',
                },
                'active' => (bool) $user->isActive,
            ],
            'activity' => $activity->map(fn ($entry) => [
                'action' => $entry->action,
                'actor' => $entry->userName,
                'at' => $entry->createdAt,
                'category' => AuditLogFields::category($entry->action ?? '', $entry->entityType ?? ''),
            ])->values(),
        ];
    }
}
