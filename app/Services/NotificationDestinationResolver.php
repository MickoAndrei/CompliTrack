<?php

namespace App\Services;

use App\Models\{ArchiveDocument, Audit, Notification, User};
use App\Support\MongoId;

/** Resolves notification links only through records the current recipient can still access. */
class NotificationDestinationResolver
{
    /** Build notification filters from current authorized workflow records, never from read status. */
    public function actionableNotificationConditions(User $actor): array
    {
        $role = (int) $actor->roleId;
        $conditions = [];
        if ($role === 3) {
            foreach (app(AuditeeEvidenceService::class)->addressedAudits($actor)->get(['status', 'evidenceRequests']) as $audit) {
                if (!in_array($audit->status, ['draft', 'ready', 'returned'], true)) { continue; }
                foreach ($audit->evidenceRequests ?? [] as $request) {
                    if ((string) ($request['auditeeId'] ?? '') === (string) $actor->getKey()
                        && in_array($request['status'] ?? '', ['requested', 'needs_information'], true)
                        && preg_match('/^[a-f0-9-]{36}$/i', (string) ($request['id'] ?? ''))) {
                        $conditions[] = ['dedupeKey' => 'request:'.$request['id']];
                    }
                }
            }
        } elseif (in_array($role, [1, 2], true)) {
            $auditStatus = $role === 1 ? 'submitted' : 'returned';
            foreach (app(AtlWorkspace::class)->audits($actor)->where('status', $auditStatus)->get(['_id']) as $audit) {
                $conditions[] = ['type' => $role === 1 ? 'audit_submitted' : 'audit_returned',
                    'dedupeKey' => ['$regex' => '^audit:'.preg_quote((string) $audit->getKey(), '/').':']];
            }
            if ($role === 2) {
                foreach (app(AtlWorkspace::class)->audits($actor)->get(['status', 'evidenceRequests']) as $audit) {
                    if (!in_array($audit->status, ['draft', 'ready', 'returned'], true)) { continue; }
                    foreach ($audit->evidenceRequests ?? [] as $request) {
                        if (($request['status'] ?? '') !== 'response_submitted') { continue; }
                        foreach ($request['responses'] ?? [] as $response) {
                            if (preg_match('/^[a-f0-9-]{36}$/i', (string) ($response['submissionKey'] ?? ''))) {
                                $conditions[] = ['type' => 'evidence_submitted', 'dedupeKey' => 'response:'.$response['submissionKey']];
                            }
                        }
                    }
                }
            }
            $carStatus = $role === 1 ? 'closure_recommended' : 'awaiting_verification';
            $checks = app(RoleScopeService::class)->checks($actor)->where('result', 'non_compliant')
                ->where(function ($query) use ($carStatus, $role) {
                    $query->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues([$carStatus]));
                    if ($role === 2) {
                        $query->orWhere(fn ($plans) => $plans->where('correctiveStatus', 'in_progress')->where('planReview.decision', 'pending'));
                    }
                })->get(['_id']);
            if ($checks->isNotEmpty()) {
                $conditions[] = ['relatedCheckId' => ['$in' => $checks->map(fn ($check) => MongoId::parse((string) $check->getKey()))->all()]];
            }
        } elseif ($role === 0) {
            foreach (ArchiveDocument::where('ownershipVerified', true)->where('auditPlan.status', 'submitted')
                ->where('auditPlan.workflowSchema', '>=', 2)->get(['_id']) as $plan) {
                $conditions[] = ['type' => 'audit_plan_submitted',
                    'dedupeKey' => ['$regex' => '^audit-plan-submitted:'.preg_quote((string) $plan->getKey(), '/').':']];
            }
        }
        return $conditions;
    }

    public function isActionRequired(User $actor, Notification $notification): bool
    {
        $type = (string) $notification->type;
        $role = (int) $actor->roleId;
        if ($type === 'audit_plan_submitted' && $role === 0
            && preg_match('/^audit-plan-submitted:([a-f0-9]{24}):([0-9]+)$/i', (string) $notification->dedupeKey, $match)) {
            return ArchiveDocument::where('_id', MongoId::parse($match[1]))
                ->where('ownershipVerified', true)->where('auditPlan.status', 'submitted')
                ->where('auditPlan.workflowSchema', '>=', 2)->where('auditPlan.version', (int) $match[2])->exists();
        }
        if ($type === 'evidence_requested' && $role === 3) {
            if (!preg_match('/^request:([a-f0-9-]{36})/i', (string) $notification->dedupeKey, $match)) { return false; }
            $audit = $this->auditForRequest($actor, $match[1]);
            $entry = collect($audit?->evidenceRequests ?? [])->firstWhere('id', $match[1]);
            return $audit && in_array($audit->status, ['draft', 'ready', 'returned'], true)
                && in_array($entry['status'] ?? '', ['requested', 'needs_information'], true);
        }
        if (($type === 'audit_submitted' && $role === 1 || $type === 'audit_returned' && $role === 2)
            && in_array($role, [1, 2], true)
            && preg_match('/^audit:([a-f0-9]{24}):/i', (string) $notification->dedupeKey, $match)) {
            return app(AtlWorkspace::class)->audits($actor)->where('_id', MongoId::parse($match[1]))
                ->where('status', $role === 1 ? 'submitted' : 'returned')->exists();
        }
        if ($type === 'evidence_submitted' && $role === 2
            && preg_match('/^response:([a-f0-9-]{36})/i', (string) $notification->dedupeKey, $match)) {
            $audit = $this->auditForSubmission($actor, $match[1]);
            return $audit && in_array($audit->status ?? '', ['draft', 'ready', 'returned'], true)
                && collect($audit->evidenceRequests ?? [])->contains(fn ($entry) => ($entry['status'] ?? '') === 'response_submitted'
                    && collect($entry['responses'] ?? [])->contains('submissionKey', $match[1]));
        }
        $checkId = $notification->relatedCheckId ? (string) $notification->relatedCheckId : null;
        if (!$checkId && preg_match('/^car:([a-f0-9]{24}):/i', (string) $notification->dedupeKey, $match)) { $checkId = $match[1]; }
        if ($checkId && in_array($role, [1, 2, 3], true)) {
            $check = app(RoleScopeService::class)->checks($actor)->where('_id', MongoId::parse($checkId))->first();
            if (!$check) { return false; }
            $status = \App\Support\CarStatus::canonical($check->correctiveStatus);
            return match ($role) {
                2 => $status === 'awaiting_verification' || ($status === 'in_progress' && ($check->planReview['decision'] ?? null) === 'pending'),
                1 => $status === 'closure_recommended',
                3 => in_array($status, ['open', 'in_progress', 'returned_for_revision'], true),
                default => false,
            };
        }
        return false;
    }

    public function resolve(User $actor, Notification $notification): ?string
    {
        $role = (int) $actor->roleId;
        $destination = is_string($notification->destination) ? $notification->destination : null;
        $requestId = null;
        $auditId = null;

        if ($notification->type === 'audit_plan_published' || $notification->type === 'audit_plan_published_assignment') {
            if ($role === 3) { return '/auditee/dashboard'; }
            if ($role === 2 && !$destination) { return '/audits'; }
            if (in_array($role, [0, 1], true) && preg_match('/^audit-plan-publication:([a-f0-9]{64}):/i', (string) $notification->dedupeKey, $publication)) {
                $plan = ArchiveDocument::where('auditPlan.publication.key', $publication[1])->whereNull('deletedAt')->first();
                if ($plan && app(AuditPlanWorkflow::class)->approvalQuery($actor)->where('_id', $plan->getKey())->exists()) {
                    return '/audit-plans?plan='.(string) $plan->getKey();
                }
                return null;
            }
        }

        if ($destination && preg_match('~^/auditee/evidence-requests(?:\?([^#]*))?(?:#request-([a-f0-9-]{36}))?$~i', $destination, $match)) {
            parse_str($match[1] ?? '', $query);
            $requestId = $query['requestId'] ?? ($match[2] ?? null);
            $auditId = $query['auditId'] ?? null;
        }

        $dedupe = (string) ($notification->dedupeKey ?? '');
        if (!$requestId && preg_match('/^response-review:([a-f0-9-]{36})/i', $dedupe, $match)) {
            $audit = $this->auditForSubmission($actor, $match[1]);
            $entry = collect($audit?->evidenceRequests ?? [])->first(fn ($row) => collect($row['responses'] ?? [])->contains('submissionKey', $match[1]));
            $requestId = $entry['id'] ?? null;
            $auditId = $audit ? (string) $audit->getKey() : null;
        }
        if (!$requestId && preg_match('/^request:([a-f0-9-]{36})/i', $dedupe, $match)) {
            $requestId = $match[1];
        }
        if (!$requestId && preg_match('/^response:([a-f0-9-]{36})/i', $dedupe, $match)) {
            // Response keys are submission UUIDs; resolve them against the authorized audit below.
            $audit = $this->auditForSubmission($actor, $match[1]);
            if ($audit) {
                $entry = collect($audit->evidenceRequests ?? [])->first(fn ($row) => collect($row['responses'] ?? [])->contains('submissionKey', $match[1]));
                $requestId = $entry['id'] ?? null;
                $auditId = (string) $audit->getKey();
            }
        }

        if ($requestId && in_array($role, [2, 3], true)) {
            $audit = $this->auditForRequest($actor, $requestId, $auditId);
            if (!$audit) { return null; }
            return $role === 3
                ? '/auditee/evidence-requests?'.http_build_query(['auditId' => (string) $audit->getKey(), 'requestId' => $requestId])
                : '/audits/'.(string) $audit->getKey().'#evidence-requests/'.$requestId;
        }

        if (!$destination && $notification->relatedCheckId) {
            $id = (string) $notification->relatedCheckId;
            $destination = match ($role) {
                3 => '/auditee/finding-details/'.$id,
                2 => '/auditor/checks/'.$id,
                1 => '/admin/compliance-records',
                default => null,
            };
        }
        if (!$destination && preg_match('/^audit:([a-f0-9]{24}):/i', $dedupe, $match)) {
            $destination = in_array($role, [1, 2], true) ? '/audits/'.$match[1]
                : ($role === 3 ? '/auditee/my-findings' : null);
        }
        if (!$destination && preg_match('/^car:([a-f0-9]{24}):/i', $dedupe, $match)) {
            $destination = match ($role) {
                3 => '/auditee/finding-details/'.$match[1],
                2 => '/auditor/checks/'.$match[1],
                1 => '/admin/compliance-records',
                default => null,
            };
        }

        if (!$destination) {
            $destination = match (true) {
                str_contains((string) $notification->type, 'audit_plan') => match ($role) {
                    0, 1 => '/audit-plans', 2 => '/audits', 3 => '/auditee/dashboard', default => null,
                },
                str_contains((string) $notification->type, 'corrective') || str_contains((string) $notification->type, 'car_') => match ($role) {
                    2 => '/auditor/corrective-actions', 1 => '/admin/compliance-records', 3 => '/auditee/my-findings', default => null,
                },
                str_contains((string) $notification->type, 'evidence') => match ($role) {
                    2 => '/audits', 1 => '/admin/compliance-records', 3 => '/auditee/evidence-requests', default => null,
                },
                str_contains((string) $notification->type, 'audit') => match ($role) {
                    1, 2 => '/audits', 3 => '/auditee/my-findings', 0 => '/audit-plans', default => null,
                },
                in_array((string) $notification->type, ['corrective_action_created', 'corrective_evidence_submitted', 'car_verification_failed', 'car_closure_recommended', 'car_atl_endorsed', 'car_returned', 'status_changed', 'compliant_confirmed'], true) => match ($role) {
                    3 => '/auditee/my-findings', 2 => '/auditor/corrective-actions', 1 => '/admin/compliance-records', default => null,
                },
                default => null,
            };
        }

        if (!is_string($destination) || preg_match('/[\\\\\x00-\x20]/', $destination)
            || !str_starts_with($destination, '/') || str_starts_with($destination, '//')) { return null; }
        $destination = preg_replace('~^/(super-admin|admin|auditor|auditee)/archives(?=[?#]|$)~', '/$1/documents', $destination);
        $path = parse_url($destination, PHP_URL_PATH);
        if (!is_string($path)) { return null; }
        $allowed = match ($role) {
            0 => preg_match('~^/super-admin/(?:dashboard|notifications|users|roles|organizations|documents|logs|settings|help|profile)$~i', $path)
                || preg_match('~^/audit-plans(?:/[a-f0-9]{24})?$~i', $path),
            1 => preg_match('~^/admin/(?:dashboard|notifications|organizations|users|compliance-records|documents|reports|help|profile)$~i', $path)
                || preg_match('~^/audits(?:/[a-f0-9]{24})?$~i', $path) || preg_match('~^/audit-plans(?:/[a-f0-9]{24})?$~i', $path),
            2 => preg_match('~^/auditor/(?:dashboard|notifications|historical-records|checks(?:/[a-f0-9]{24})?|documents|corrective-actions|help|profile)$~i', $path)
                || preg_match('~^/audits(?:/[a-f0-9]{24})?$~i', $path) || preg_match('~^/audit-plans(?:/[a-f0-9]{24})?$~i', $path),
            3 => preg_match('~^/auditee/(?:dashboard|notifications|evidence-requests|my-findings|finding-details/[a-f0-9]{24}|documents|help|profile)$~i', $path),
            default => false,
        };
        if (!$allowed) { return null; }

        if (preg_match('~^/audits/([a-f0-9]{24})$~i', $path, $match)) {
            abort_unless(app(AtlWorkspace::class)->audits($actor)->where('_id', MongoId::parse($match[1]))->exists(), 404);
        } elseif (preg_match('~^/(?:auditor/checks|auditee/finding-details)/([a-f0-9]{24})$~i', $path, $match)) {
            $check = app(RoleScopeService::class)->checks($actor)->where('_id', MongoId::parse($match[1]))->firstOrFail();
            abort_unless(app(RoleScopeService::class)->canAccessDepartment($actor, MongoId::parse((string) $check->departmentId)), 404);
            if ($role === 2 && $notification->type === 'evidence_uploaded' && $check->result === 'non_compliant'
                && filled($check->correctiveStatus) && !in_array($check->correctiveStatus, ['proposed', 'draft'], true)) {
                return '/auditor/corrective-actions?car='.(string) $check->getKey();
            }
        }

        return $destination;
    }

    public function actionableCount(User $actor): int
    {
        if ((int) $actor->roleId === 3) {
            $count = 0;
            foreach (app(AuditeeEvidenceService::class)->addressedAudits($actor)->get(['status', 'evidenceRequests']) as $audit) {
                if (!in_array($audit->status, ['draft', 'ready', 'returned'], true)) { continue; }
                $count += collect($audit->evidenceRequests ?? [])->filter(fn ($row) => (string) ($row['auditeeId'] ?? '') === (string) $actor->getKey()
                    && in_array($row['status'] ?? '', ['requested', 'needs_information'], true))->count();
            }
            return $count;
        }
        if (in_array((int) $actor->roleId, [1, 2], true)) {
            $auditStatus = (int) $actor->roleId === 1 ? 'submitted' : 'returned';
            $auditCount = app(AtlWorkspace::class)->audits($actor)->where('status', $auditStatus)->count();
            $responseCount = 0;
            if ((int) $actor->roleId === 2) {
                foreach (app(AtlWorkspace::class)->audits($actor)->whereIn('status', ['draft', 'ready', 'returned'])->get(['evidenceRequests']) as $audit) {
                    $responseCount += collect($audit->evidenceRequests ?? [])->where('status', 'response_submitted')->count();
                }
            }
            $carStatus = (int) $actor->roleId === 1 ? 'closure_recommended' : 'awaiting_verification';
            return $auditCount + $responseCount + app(RoleScopeService::class)->checks($actor)->where('result', 'non_compliant')
                ->where(function ($query) use ($carStatus, $actor) {
                    $query->whereIn('correctiveStatus', \App\Support\CarStatus::storedValues([$carStatus]));
                    if ((int) $actor->roleId === 2) {
                        $query->orWhere(fn ($plans) => $plans->where('correctiveStatus', 'in_progress')->where('planReview.decision', 'pending'));
                    }
                })->count();
        }
        if ((int) $actor->roleId === 0) {
            return ArchiveDocument::where('ownershipVerified', true)->whereIn('auditPlan.status', ['submitted'])
                ->where('auditPlan.workflowSchema', '>=', 2)->count();
        }
        return 0;
    }

    private function auditForRequest(User $actor, string $requestId, ?string $auditId = null): ?Audit
    {
        $query = match ((int) $actor->roleId) {
            3 => app(AuditeeEvidenceService::class)->addressedAudits($actor),
            1, 2 => app(AtlWorkspace::class)->audits($actor),
            default => null,
        };
        if (!$query) { return null; }
        $element = ['id' => $requestId];
        if ((int) $actor->roleId === 3) { $element['auditeeId'] = (string) $actor->getKey(); }
        $query->whereRaw(['evidenceRequests' => ['$elemMatch' => $element]]);
        if ($auditId && preg_match('/^[a-f0-9]{24}$/i', $auditId)) { $query->where('_id', MongoId::parse($auditId)); }
        return $query->first();
    }

    private function auditForSubmission(User $actor, string $submissionId): ?Audit
    {
        if (!in_array((int) $actor->roleId, [1, 2, 3], true)) { return null; }
        $audits = (int) $actor->roleId === 3
            ? app(AuditeeEvidenceService::class)->addressedAudits($actor)
            : app(AtlWorkspace::class)->audits($actor);
        return $audits->whereRaw(['evidenceRequests' => ['$elemMatch' => [
            'responses' => ['$elemMatch' => ['submissionKey' => $submissionId]],
        ]]])->first();
    }
}
