<?php

namespace App\Services;

use App\Models\ArchiveDocument;
use App\Models\AuditLog;
use App\Models\ComplianceCheck;
use App\Models\Department;
use App\Models\Notification;
use App\Models\User;
use MongoDB\BSON\ObjectId;

class RoleScopeService
{
    public function canAccessAuditBusiness(User $actor): bool
    {
        return (bool) $actor->isActive && in_array((int) $actor->roleId, [1, 2, 3], true);
    }

    public function users(User $actor)
    {
        $query = User::query();

        return match ((int) $actor->roleId) {
            0 => $query,
            1 => $query->whereIn('roleId', [2, 3])
                ->whereIn('departmentId', app(OrganizationScope::class)->values(app(OrganizationScope::class)->administrativeIds($actor, true))),
            2 => $query->where('roleId', 3)
                ->whereIn('departmentId', app(OrganizationScope::class)->values(app(OrganizationScope::class)->units(true)->whereIn('_id', $this->assignedDepartmentIds($actor))->get(['_id'])->modelKeys())),
            3 => $query->where('_id', $actor->getKey()),
            default => $query->whereRaw(['_id' => null]),
        };
    }

    public function departments(User $actor)
    {
        $query = ((int) $actor->roleId === 0 ? Department::query() : app(OrganizationScope::class)->units(true))
            ->whereNotIn('unitType', ['college_office', 'legacy_unclassified']);

        return match ((int) $actor->roleId) {
            0 => $query,
            1 => $query->whereIn('_id', app(OrganizationScope::class)->values(app(OrganizationScope::class)->administrativeIds($actor, true))),
            2 => $query->whereIn('_id', $this->assignedDepartmentIds($actor)),
            3 => $query->where('_id', $this->objectId($actor->departmentId)),
            default => $query->whereRaw(['_id' => null]),
        };
    }

    public function archives(User $actor)
    {
        return app(QmsArchiveAccess::class)->documents($actor);
    }

    public function checks(User $actor)
    {
        $query = ComplianceCheck::query();
        if (!$this->canAccessAuditBusiness($actor)) {
            return $query->whereRaw(['_id' => ['$exists' => false]]);
        }
        if ((int) $actor->roleId !== 0) {
            $query->whereIn('departmentId', app(OrganizationScope::class)->values(app(OrganizationScope::class)->units(true)->get(['_id'])->modelKeys()));
        }

        return match ((int) $actor->roleId) {
            1 => $query->whereIn('departmentId', app(OrganizationScope::class)->values(app(OrganizationScope::class)->administrativeIds($actor, true))),
            2 => $query->where('auditorId', new ObjectId((string) $actor->getKey()))
                ->whereIn('departmentId', app(OrganizationScope::class)->values(app(QmsRepositoryPolicy::class)->auditorUnitIds($actor))),
            3 => $query->whereIn('auditeeId', [new ObjectId((string) $actor->getKey()), (string) $actor->getKey()])
                ->whereNotIn('correctiveStatus', ['proposed', 'draft']),
            default => $query->whereRaw(['_id' => null]),
        };
    }

    public function notifications(User $actor)
    {
        return Notification::where('recipientUserId', new ObjectId((string) $actor->getKey()))
            ->where('isCleared', '!=', true);
    }

    public function auditLogs(User $actor)
    {
        abort_unless($actor->isActive && (int) $actor->roleId === 0, 403);

        return AuditLog::query()->whereRaw(\App\Support\AuditLogFields::technicalFilter());
    }

    public function canAccessDepartment(User $actor, ObjectId $departmentId): bool
    {
        if (!$actor->isActive) { return false; }
        if ((int) $actor->roleId === 0) {
            return false;
        }

        if ((int) $actor->roleId === 1) {
            return in_array((string) $departmentId, array_map('strval', app(OrganizationScope::class)->administrativeIds($actor, true)), true);
        }

        if (!app(OrganizationScope::class)->units(true)->where('_id', $departmentId)->exists()) { return false; }

        if ((int) $actor->roleId === 2) {
            return app(QmsRepositoryPolicy::class)->auditorUnitAllowed($actor, (string) $departmentId);
        }

        return in_array(
            (string) $departmentId,
            array_map('strval', $this->assignedDepartmentIds($actor, includeHomeDepartment: (int) $actor->roleId === 3)),
            true,
        );
    }

    public function assignedDepartmentIds(User $actor, bool $includeHomeDepartment = false): array
    {
        $ids = (int) $actor->roleId === 2
            ? app(QmsRepositoryPolicy::class)->auditorUnitIds($actor)
            : ($actor->assignedDepartmentIds ?? []);
        if ($includeHomeDepartment && $actor->departmentId) {
            $ids[] = $actor->departmentId;
        }

        return array_values(array_unique(array_map(
            static fn ($id) => $id instanceof ObjectId ? $id : new ObjectId((string) $id),
            $ids,
        ), SORT_REGULAR));
    }

    private function objectId(?string $id): ?ObjectId
    {
        return $id ? new ObjectId($id) : null;
    }
}
