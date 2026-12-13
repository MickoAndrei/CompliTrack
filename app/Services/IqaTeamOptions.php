<?php

namespace App\Services;

use App\Models\{Department, User};

class IqaTeamOptions
{
    public function forUnits(User $actor, $units, string $from, string $to): array
    {
        $eligibility = app(IqaTeamEligibility::class); $registry = app(IqaClusterRegistry::class);
        $allowed = $units->filter(fn ($u) => $eligibility->allows($actor, $u, $from, $to));
        $auditors = User::where('roleId', 2)->where('isActive', true)->get(['fullName','roleId','isActive','departmentId','assignedDepartmentIds','conflictDepartmentIds'])->map(function ($person) use ($allowed, $eligibility, $registry, $from, $to) {
            $unitIds = $allowed->filter(fn ($u) => $eligibility->allows($person, $u, $from, $to))->map(fn ($u) => (string) $u->getKey())->values()->all();
            $designations = $allowed->filter(fn ($u) => in_array((string) $u->getKey(), $unitIds, true))->map(fn ($u) =>
                $eligibility->designation($person, $u, $registry->context('unit', $u, $from, $to), $from, $to))->filter()->unique('id')->values()->all();
            $home = $person->departmentId ? Department::find($person->departmentId) : null;
            return ['id' => (string) $person->getKey(), 'name' => $person->fullName, 'unitIds' => $unitIds,
                'affiliation' => $home?->departmentName ?: 'Home affiliation not recorded', 'designations' => $designations,
                'detail' => implode(' · ', array_unique(array_merge(array_column($designations, 'clusterName'), [$home?->departmentName ?: 'Home affiliation not recorded'])))];
        })->values()->all();
        return ['iqaContext' => $allowed->count() === $units->count() && $units->isNotEmpty() ? $eligibility->snapshot(['scheduleStart'=>$from,'scheduleEnd'=>$to,'teamMembers'=>[]], $actor, $units) : null,
            'auditors' => $auditors, 'preparerUnitIds' => $allowed->map(fn ($u) => (string) $u->getKey())->values()->all(),
            'unitContexts' => $units->mapWithKeys(fn ($u) => [(string) $u->getKey() => $registry->context('unit', $u, $from, $to)])->all(),
            'currentPreparer' => ['id' => (string) $actor->getKey(), 'name' => $actor->fullName]];
    }
}
