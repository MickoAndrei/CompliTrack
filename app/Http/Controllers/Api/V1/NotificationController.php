<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Notification;
use App\Models\NotificationBroadcast;
use App\Services\AtlWorkspace;
use App\Services\AuditLogService;
use App\Services\RoleScopeService;
use App\Services\NotificationDestinationResolver;
use App\Services\StructuredBroadcast;
use App\Support\MongoId;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function __construct(
        private readonly RoleScopeService $scopes,
        private readonly AuditLogService $auditLogs,
    ) {}

    public function index(Request $request)
    {
        $request->validate([
            'status' => ['nullable', 'in:all,unread,read,sent'],
            'search' => ['nullable', 'string', 'max:200'],
            'type' => ['nullable', 'string', 'max:100'],
            'countOnly' => ['sometimes', 'boolean'],
        ]);
        if ($request->query('status') === 'sent') {
            return $this->sentBroadcasts($request);
        }

        $query = $this->scopes->notifications($request->user());
        if ($request->boolean('unread')) {
            $query->where('isRead', false);
        }
        if ($request->query('status') === 'unread') {
            $query->where('isRead', false);
        }
        if ($request->query('status') === 'read') {
            $query->where('isRead', true);
        }
        if ($request->boolean('actionRequired')) {
            $conditions = app(NotificationDestinationResolver::class)->actionableNotificationConditions($request->user());
            $query->whereRaw($conditions ? ['$or' => $conditions] : ['_id' => ['$exists' => false]]);
        }
        if ($request->filled('type')) {
            $query->where('type', $request->query('type'));
        }
        if ($request->filled('search')) {
            $search = '/'.preg_quote(trim((string) $request->query('search')), '/').'/i';
            $query->where(function ($query) use ($search) {
                $query->where('title', 'regex', $search)
                    ->orWhere('message', 'regex', $search);
            });
        }
        if ($request->boolean('countOnly')) {
            return response()->json(['data' => [], 'meta' => ['total' => $query->count()]]);
        }
        $unreadCount = $request->boolean('includeSummary')
            ? $this->scopes->notifications($request->user())->where('isRead', false)->count() : null;
        $page = $query->orderBy('createdAt', 'desc')->orderBy('_id', 'desc')
            ->paginate(min(max((int) $request->query('perPage', 20), 1), 100));
        $actionableIds = [];
        if ($page->items() !== []) {
            $conditions = app(NotificationDestinationResolver::class)->actionableNotificationConditions($request->user());
            if ($conditions) {
                $actionableIds = $this->scopes->notifications($request->user())
                    ->whereIn('_id', collect($page->items())->map(fn ($row) => $row->getKey())->all())
                    ->whereRaw(['$or' => $conditions])->get(['_id'])
                    ->map(fn ($row) => (string) $row->getKey())->all();
            }
        }
        $data = collect($page->items())->map(fn (Notification $notification) => $this->serialize($notification, $actionableIds));

        return response()->json([
            'data' => $data,
            'meta' => [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => $page->lastPage(),
                'unreadCount' => $unreadCount,
                'actionRequiredCount' => $request->boolean('includeSummary')
                    ? app(NotificationDestinationResolver::class)->actionableCount($request->user()) : null,
            ],
        ]);
    }

    public function show(Request $request, string $id)
    {
        $notification = $this->scopes->notifications($request->user())->where('_id', MongoId::parse($id))->firstOrFail();

        return response()->json(['data' => $this->serialize($notification)]);
    }

    public function open(Request $request, string $id)
    {
        $notification = $this->scopes->notifications($request->user())->where('_id', MongoId::parse($id))->firstOrFail();
        if (! $notification->isRead) {
            $notification->isRead = true;
            $notification->save();
            $this->auditLogs->record($request, 'Read notification', 'notification', $notification->getKey());
        }

        $destination = app(NotificationDestinationResolver::class)->resolve($request->user(), $notification);
        if (! $destination) {
            $actionTypes = ['evidence_requested', 'evidence_submitted', 'evidence_reviewed', 'evidence_needs_information', 'audit_submitted', 'audit_plan_submitted',
                'corrective_action_created', 'corrective_evidence_submitted', 'car_verification_failed', 'car_closure_recommended', 'car_atl_endorsed', 'car_returned'];
            $recordLinked = preg_match('/^(?:audit|request|response|car):/i', (string) $notification->dedupeKey) === 1;
            if ($notification->announcement || (!$notification->destination && !$recordLinked && !in_array((string) $notification->type, $actionTypes, true))) {
                $role = (int) $request->user()->roleId;
                $inbox = match ($role) { 0 => '/super-admin/notifications', 1 => '/admin/notifications', 2 => '/auditor/notifications', default => '/auditee/notifications' };
                return redirect($inbox.'?notificationId='.urlencode((string) $notification->getKey()));
            }
            return response()->view('notifications.unavailable', status: 404);
        }

        // The existing destination controller performs its normal scope checks too.
        return redirect($destination);
    }

    public function markRead(Request $request, string $id)
    {
        $notification = $this->scopes->notifications($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
        if (! $notification->isRead) {
            $notification->isRead = true;
            $notification->save();
            $this->auditLogs->record($request, 'Read notification', 'notification', $notification->getKey());
        }

        return response()->json(['data' => $this->serialize($notification->fresh())]);
    }

    public function markAllRead(Request $request)
    {
        $this->scopes->notifications($request->user())
            ->where('isRead', false)
            ->update(['isRead' => true]);
        $this->auditLogs->record($request, 'Read all notifications', 'notification');

        return response()->json(['message' => 'Notifications marked as read.']);
    }

    public function clearAll(Request $request)
    {
        $this->scopes->notifications($request->user())
            ->update(['isRead' => true, 'isCleared' => true]);
        $this->auditLogs->record($request, 'Cleared notifications', 'notification');

        return response()->json(['message' => 'Notifications cleared.']);
    }

    public function broadcastOptions(Request $request, StructuredBroadcast $broadcast)
    {
        return response()->json($broadcast->options($request->user()));
    }

    private function sentBroadcasts(Request $request)
    {
        $actor = $request->user();
        abort_unless((int) $actor->roleId === 1, 403);

        $query = NotificationBroadcast::where('senderId', MongoId::parse((string) $actor->getKey()))
            ->where('announcement.senderRole', 1)
            ->where('complete', true);
        if ($request->filled('search')) {
            $search = '/'.preg_quote(trim((string) $request->query('search')), '/').'/i';
            $query->where(fn ($query) => $query->where('form.title', 'regex', $search)->orWhere('message', 'regex', $search));
        }
        if ($request->boolean('countOnly')) {
            return response()->json(['data' => [], 'meta' => ['total' => $query->count()]]);
        }

        $page = $query->orderBy('sentAt', 'desc')->orderBy('_id', 'desc')
            ->paginate(min(max((int) $request->query('perPage', 20), 1), 100));

        return response()->json([
            'data' => $page->getCollection()->map(fn (NotificationBroadcast $broadcast) => [
                '_id' => (string) $broadcast->getKey(),
                'title' => $broadcast->form['title'],
                'message' => $broadcast->message,
                'announcement' => $broadcast->announcement,
                'category' => 'Announcement',
                'isSent' => true,
                'recipientCount' => count($broadcast->form['recipientIds']),
                'createdAt' => $broadcast->sentAt,
            ]),
            'meta' => [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => $page->lastPage(),
            ],
        ]);
    }

    public function broadcast(Request $request, StructuredBroadcast $broadcast)
    {
        if (! $request->has('message') || $request->hasAny(['submissionId', 'title', 'audience'])) {
            return $broadcast->send($request);
        }

        $data = $request->validate([
            'departmentId' => ['required', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'message' => ['required', 'string', 'not_regex:/^\s*$/', 'max:2000'],
        ]);
        $departmentId = MongoId::parse($data['departmentId'], 'departmentId');
        $department = $this->scopes->departments($request->user())
            ->where('_id', $departmentId)
            ->where('isActive', true)
            ->firstOrFail();
        $recipients = $this->scopes->users($request->user())
            ->whereIn('roleId', [2, 3])
            ->whereIn('departmentId', [$departmentId, (string) $departmentId])
            ->where('isActive', true)
            ->get(['_id']);

        foreach ($recipients as $recipient) {
            Notification::create([
                'recipientUserId' => $recipient->getKey(),
                'senderUserId' => $request->user()->getKey(),
                'type' => 'admin_broadcast',
                'title' => 'Broadcast Notification',
                'message' => trim($data['message']),
                'isRead' => false,
            ]);
        }

        $this->auditLogs->record(
            $request,
            'Broadcast notification to department auditors and auditees',
            'department',
            $department->getKey(),
        );

        return response()->json([
            'message' => 'Broadcast notification created.',
            'recipientCount' => $recipients->count(),
            'departmentName' => $department->departmentName,
        ], 201);
    }

    private function serialize(Notification $notification, ?array $actionableIds = null): array
    {
        $type = $notification->type ?? 'general';

        return [
            '_id' => (string) $notification->getKey(),
            'title' => $notification->title ?: 'Account update',
            'message' => $notification->message,
            'type' => $type,
            'announcement' => $notification->announcement,
            'category' => match (true) {
                str_contains($type, 'evidence') => 'Evidence',
                str_contains($type, 'audit') => 'Audit',
                in_array($type, ['status_changed', 'corrective_action_created']) => 'Corrective action',
                $type === 'admin_broadcast' => 'Announcement',
                str_contains($type, 'security') => 'Security',
                default => 'Update',
            },
            'isRead' => (bool) $notification->isRead,
            'createdAt' => $notification->createdAt,
            'relatedCheckId' => $notification->relatedCheckId ? (string) $notification->relatedCheckId : null,
            'destination' => '/api/v1/notifications/'.$notification->getKey().'/open',
            'auditPlanId' => $type === 'audit_plan_submitted'
                && preg_match('/^audit-plan-submitted:([a-f0-9]{24}):[0-9]+$/i', (string) $notification->dedupeKey, $planMatch)
                ? $planMatch[1] : null,
            'actionRequired' => $actionableIds !== null
                ? in_array((string) $notification->getKey(), $actionableIds, true)
                : app(NotificationDestinationResolver::class)->isActionRequired(auth()->user(), $notification),
            'actionLabel' => $this->actionLabel($type),
        ];
    }

    private function actionLabel(string $type): string
    {
        return match (true) {
            $type === 'evidence_requested' => 'Submit Evidence',
            $type === 'audit_plan_submitted' => 'Review Audit Plan',
            in_array($type, ['evidence_submitted', 'audit_submitted']) => 'Review Evidence',
            str_contains($type, 'audit') => 'Open Audit',
            str_contains($type, 'corrective'), str_contains($type, 'car_') => 'View Corrective Action',
            $type === 'admin_broadcast' => 'View Announcement',
            default => 'View details',
        };
    }
}
