<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Carbon;

class SuperAdminDashboard
{
    public function __construct(private RoleScopeService $scopes) {}

    public function summary(User $actor): array
    {
        abort_unless((int) $actor->roleId === 0 && $actor->isActive, 403);
        $departments = app(OrganizationScope::class)->units()->where('unitType', 'academic_department')
            ->where('ownershipVerified', true)
            ->count();
        return [
            'stats' => [
                'totalUsers' => $this->scopes->users($actor)->count(),
                'cetDepartments' => $departments,
            ],
            'userGrowth' => $this->userGrowth($actor),
            'generatedAt' => now()->utc()->toIso8601String(),
        ];
    }

    private function userGrowth(User $actor): array
    {
        $dates = $this->scopes->users($actor)->get(['createdAt', 'created_at'])->map(function ($user) {
            try {
                $value = $user->createdAt ?? $user->created_at;
                return $value ? Carbon::parse($value)->utc() : null;
            } catch (\Throwable) { return null; }
        })->filter();
        $start = now()->utc()->startOfMonth()->subMonths(5);
        return collect(range(0, 5))->map(function ($offset) use ($dates, $start) {
            $month = $start->copy()->addMonths($offset);
            return ['month' => $month->format('M Y'), 'count' => $dates->filter(fn ($date) => $date->lt($month->copy()->addMonth()))->count()];
        })->all();
    }
}
