<?php

namespace App\Services;

use App\Models\User;
use MongoDB\BSON\UTCDateTime;

class SuperAdminDashboard
{
    public function __construct(private RoleScopeService $scopes) {}

    public function summary(User $actor): array
    {
        abort_unless((int) $actor->roleId === 0 && $actor->isActive, 403);
        $now = now()->utc();
        $start = $now->copy()->startOfMonth()->subMonths(5);
        // Registered accounts include inactive identities; D-01 excludes test/archived identities.
        $filter = ['isTest' => ['$ne' => true], 'isTestAccount' => ['$ne' => true],
            'isArchived' => ['$ne' => true], 'archivedAt' => null, 'deletedAt' => null,
            'status' => ['$nin' => ['archived', 'test']]];
        $date = ['$convert' => ['input' => ['$ifNull' => ['$createdAt', '$created_at']],
            'to' => 'date', 'onError' => null, 'onNull' => null]];
        $counts = ['total' => ['$sum' => 1], 'active' => ['$sum' => ['$cond' => [
            ['$and' => [['$eq' => ['$isActive', true]],
                ['$not' => [['$in' => ['$status', ['pending', 'pending_activation', 'suspended', 'inactive']]]]]]], 1, 0]]],
            'unknownDates' => ['$sum' => ['$cond' => [['$eq' => ['$date', null]], 1, 0]]]];
        for ($i = 0; $i < 6; $i++) {
            $end = new UTCDateTime($start->copy()->addMonths($i + 1));
            $counts['month'.$i] = ['$sum' => ['$cond' => [['$and' => [
                ['$ne' => ['$date', null]], ['$lt' => ['$date', $end]],
                ['$lte' => ['$date', new UTCDateTime($now)]],
            ]], 1, 0]]];
        }
        $rows = User::raw(fn ($collection) => $collection->aggregate([
            ['$match' => $filter], ['$project' => ['isActive' => 1, 'status' => 1, 'date' => $date]],
            ['$group' => ['_id' => null, ...$counts]],
        ], ['maxTimeMS' => 5000])->toArray());
        $row = $rows[0] ?? [];
        $growth = [];
        if (!(int) ($row['unknownDates'] ?? 0)) {
            for ($i = 0; $i < 6; $i++) {
                $growth[] = ['month' => $start->copy()->addMonths($i)->format('M Y'), 'count' => (int) ($row['month'.$i] ?? 0)];
            }
        }
        $activity = $this->scopes->auditLogs($actor)
            ->whereIn('entityType', ['authentication', 'security', 'user', 'department', 'college', 'campus', 'university'])
            ->orderBy('createdAt', 'desc')->orderBy('_id', 'desc')->limit(6)->get(['action', 'createdAt']);

        return ['stats' => ['totalUsers' => (int) ($row['total'] ?? 0), 'activeUsers' => (int) ($row['active'] ?? 0),
                'pendingActivation' => null],
            'userGrowth' => $growth,
            'growthUnavailable' => $growth === [] ? 'Account creation dates are incomplete.' : null,
            // Only recognized labels; no identifiers, actor names, arbitrary details or payloads.
            'recentTechnicalActivity' => $activity->map(fn ($event) => ['label' => $event->action,
                'at' => $event->createdAt?->toIso8601String()])->values()->all(),
            'generatedAt' => $now->toIso8601String()];
    }
}
