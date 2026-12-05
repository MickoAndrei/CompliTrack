<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Department, User};

class AuditAssignment
{
    public function assignmentSelectionsMatch(array $authorized, array $header): bool
    {
        return ($authorized['assignments'] ?? []) === ($header['assignments'] ?? []);
    }

    public function complete(ArchiveDocument $plan): bool
    {
        $a = $plan->assignmentAuthorization ?? [];
        if (!is_array($a)) { return false; }
        $decision = $plan->auditPlan ?? [];
        if (($decision['status'] ?? null) !== 'accepted' || empty($decision['approvedBy']) || empty($decision['approvedAt'])
            || ($a['approvalVersion'] ?? null) !== ($decision['version'] ?? null)
            || (string) ($a['approvedBy'] ?? '') !== (string) $decision['approvedBy']
            || ($a['approvedAt'] ?? null) !== $decision['approvedAt']) { return false; }
        if ((int) ($decision['documentVersion'] ?? 0) !== (int) ($plan->versionNumber ?: 1)
            || ($decision['documentChecksum'] ?? null) !== $plan->checksum) { return false; }
        $header = $decision['header'] ?? [];
        foreach (['cycle', 'objectives', 'campusId', 'scope', 'criteria', 'scheduleStart', 'scheduleEnd', 'procedureReference'] as $field) {
            if (($a[$field] ?? null) !== ($header[$field] ?? null)) { return false; }
        }
        if (AuditPlanCoverage::campusIds($a) !== AuditPlanCoverage::campusIds($header)) { return false; }
        foreach (['unitIds', 'reviewerIds'] as $field) {
            if (!is_array($a[$field] ?? null) || !is_array($header[$field] ?? null)) { return false; }
            $authorized = array_map('strval', $a[$field]); $approved = array_map('strval', $header[$field]);
            sort($authorized); sort($approved);
            if ($authorized !== $approved) { return false; }
        }
        if (!$this->assignmentSelectionsMatch($a, $header)) { return false; }
        return !\Illuminate\Support\Facades\Validator::make($a, [
            'unitIds' => 'required|array|min:1', 'unitIds.*' => ['required', function ($attribute, $value, $fail) {
                if (!is_scalar($value) && !$value instanceof \MongoDB\BSON\ObjectId) { $fail('Invalid unit reference.'); return; }
                if (!preg_match('/^[a-f0-9]{24}$/i', (string) $value)) { $fail('Invalid unit reference.'); }
            }],
            'scope' => 'required|string|max:3000', 'criteria' => 'required|string|max:3000',
            'scheduleStart' => 'required|date_format:Y-m-d', 'scheduleEnd' => 'required|date_format:Y-m-d|after_or_equal:scheduleStart',
            'procedureReference' => 'required|string|max:1000',
        ])->fails();
    }

    public function units()
    {
        return app(OrganizationScope::class)->units()->get();
    }

    public function eligible(User $auditor, Department $unit): bool
    {
        $id = (string) $unit->getKey();
        return app(QmsRepositoryPolicy::class)->auditorEligibleForUnit($auditor, $id);
    }

}
