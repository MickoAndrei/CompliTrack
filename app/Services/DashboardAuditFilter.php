<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit};
use App\Support\CarTimeline;
use Illuminate\Support\Collection;

class DashboardAuditFilter
{
    public const RULE = ['sometimes', 'string', 'regex:/^(latest|all|undated|[a-f0-9]{40})$/'];

    /** Include authorized cycle metadata without adding records to the dashboard results. */
    public function apply(Collection $audits, Collection $checks, string $selection, ?Collection $additionalCycleAudits = null, ?Collection $publishedPlans = null): array
    {
        $dashboardAudits = $audits->keyBy(fn (Audit $audit) => (string) $audit->getKey());
        $cycleAudits = $additionalCycleAudits === null ? $dashboardAudits : $dashboardAudits->union(
            $additionalCycleAudits->keyBy(fn (Audit $audit) => (string) $audit->getKey())
        );
        $auditIndex = $cycleAudits;
        $missing = $checks->pluck('sourceAuditId')->filter()->map(fn ($id) => (string) $id)
            ->unique()->reject(fn ($id) => $auditIndex->has($id));
        if ($missing->isNotEmpty()) {
            $sources = Audit::whereIn('_id', app(OrganizationScope::class)->values($missing->all()))
                ->get(['departmentId', 'cycle', 'iqaNumber', 'scheduleStart', 'schedule']);
            $auditIndex = $auditIndex->union($sources->keyBy(fn (Audit $audit) => (string) $audit->getKey()));
        }

        $metadata = $auditIndex->map(fn (Audit $audit) => $this->cycle($audit->only(['cycle', 'iqaNumber', 'scheduleStart', 'schedule'])));
        $auditCycles = $metadata->only($dashboardAudits->keys()->all());
        $checkCycles = $checks->mapWithKeys(function ($check) use ($auditIndex, $metadata) {
            $id = (string) $check->sourceAuditId;
            $source = $auditIndex->get($id);
            $cycle = $source && (string) $source->departmentId === (string) $check->departmentId ? $metadata->get($id) : null;
            return [(string) $check->getKey() => $cycle];
        });

        $cycles = $metadata->only($cycleAudits->keys()->all())->values()->concat($checkCycles->values());
        if ($publishedPlans !== null) {
            $cycles = $cycles->concat($publishedPlans->map(fn (ArchiveDocument $plan) => $this->cycle($plan->assignmentAuthorization))->filter());
        }
        $choices = $cycles->filter()->sortByDesc('date')->unique('value')->values()
            ->map(fn ($cycle) => ['value' => $cycle['value'], 'label' => $cycle['label']]);
        $latest = $choices->first()['value'] ?? 'all';
        if ($cycles->containsStrict(null)) { $choices->push(['value' => 'undated', 'label' => 'No recorded IQA']); }
        $choices->push(['value' => 'all', 'label' => 'All audits']);
        $selected = $choices->contains('value', $selection) ? $selection : $latest;

        return [
            'audits' => $selected === 'all' ? $audits : $audits->filter(fn (Audit $audit) => ($auditCycles->get((string) $audit->getKey())['value'] ?? 'undated') === $selected)->values(),
            'checks' => $selected === 'all' ? $checks : $checks->filter(fn ($check) => ($checkCycles->get((string) $check->getKey())['value'] ?? 'undated') === $selected)->values(),
            'filter' => ['selected' => $selected, 'options' => $choices->all()],
        ];
    }

    private function cycle(array $record): ?array
    {
        $title = trim(preg_replace('/^(?:Internal Quality Audit|IQA)(?=\s|[·:–—-]|$)[\s·:–—-]*/iu', '', trim((string) ($record['cycle'] ?? ''))));
        $number = trim((string) ($record['iqaNumber'] ?? ''));
        $schedule = CarTimeline::date($record['scheduleStart'] ?? null) ?? CarTimeline::date($record['schedule'] ?? null);
        if ($title === '' && $number === '' && !$schedule) { return null; }
        $title = $title ?: ($schedule?->format('F Y') ?? $number);

        return [
            'value' => sha1(mb_strtolower($title.'|'.$number)),
            'label' => 'IQA · '.$title.($number !== '' && $number !== $title ? ' · '.$number : ''),
            'date' => $schedule?->format('Y-m-d') ?? '',
        ];
    }
}
