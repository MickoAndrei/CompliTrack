<?php

namespace App\Services;

use App\Models\User;
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use MongoDB\BSON\ObjectId;
use MongoDB\BSON\UTCDateTime;

class StructuredBroadcast
{
    public function __construct(
        private RoleScopeService $scopes,
        private AuditLogService $logs,
        private NotificationDispatchService $notifications,
    ) {}

    private function departments(User $actor)
    {
        return $this->scopes->departments($actor)->where('isActive', true)->orderBy('departmentName')
            ->get(['_id', 'departmentName']);
    }

    private function recipients(User $actor, $departments)
    {
        $ids = $departments->map(fn ($department) => (string) $department->getKey())->values()->all();

        return $this->scopes->users($actor)->whereIn('roleId', [2, 3])->where('isActive', true)
            ->whereIn('departmentId', array_merge($ids, array_map(fn ($id) => new ObjectId($id), $ids)))
            ->orderBy('fullName')->get(['_id', 'departmentId', 'roleId', 'fullName']);
    }

    private function allUsers(User $actor)
    {
        abort_unless((int) $actor->roleId === 0, 403);

        return $this->scopes->users($actor)->where('isActive', true)
            ->whereIn('roleId', [0, 1, 2, 3])->where('_id', '!=', MongoId::parse((string) $actor->getKey()))
            ->get(['_id', 'roleId']);
    }

    private function atlAdmins(User $actor)
    {
        return $this->scopes->users($actor)->where('roleId', 1)->where('isActive', true)
            ->orderBy('fullName')->get(['_id', 'roleId', 'fullName']);
    }

    public function options(User $actor): array
    {
        $departments = $this->departments($actor);
        $isSuperAdmin = (int) $actor->roleId === 0;
        $unavailableReason = null;
        if ($departments->isEmpty()) {
            $unavailableReason = match (true) {
                $isSuperAdmin => 'no_active_departments',
                $actor->archiveResponsibility === 'cluster_administrator'
                    && ! app(IqaClusterRegistry::class)->cluster($actor->archiveCluster)?->isActive => 'cluster_assignment_required',
                default => 'no_department_access',
            };
        }

        return [
            'departments' => $departments->map(fn ($d) => ['id' => (string) $d->getKey(), 'name' => $d->departmentName])->values(),
            'allUserIds' => $isSuperAdmin && $departments->isNotEmpty()
                ? $this->allUsers($actor)->map(fn ($user) => (string) $user->getKey())->values() : [],
            'atlAdmins' => $isSuperAdmin && $departments->isNotEmpty()
                ? $this->atlAdmins($actor)->map(fn ($user) => [
                    'id' => (string) $user->getKey(), 'name' => $user->fullName, 'role' => 1,
                ])->values() : [],
            'allDepartments' => $isSuperAdmin && $departments->isNotEmpty(),
            'departmentUnavailableReason' => $unavailableReason,
            'users' => ($departments->isEmpty() ? collect() : $this->recipients($actor, $departments))->map(fn ($user) => [
                'id' => (string) $user->getKey(), 'name' => $user->fullName,
                'departmentId' => (string) $user->departmentId, 'role' => (int) $user->roleId,
            ])->values(),
        ];
    }

    private function receipt(array $result, ?int $queued): array
    {
        $count = $result['recipientCount'];
        $inboxes = $count === 1 ? '1 inbox' : "$count inboxes";
        $summary = match ($queued) {
            null => 'Phone alert status unavailable.',
            0 => 'No phone alerts queued.',
            1 => '1 phone alert queued.',
            default => "$queued phone alerts queued.",
        };

        return $result + [
            'queuedPushCount' => $queued,
            'message' => "Sent to $inboxes in {$result['departmentName']}. $summary",
        ];
    }

    public function send(Request $request)
    {
        $data = $request->validate([
            'submissionId' => ['required', 'uuid'],
            'title' => ['required', 'string', 'max:160'],
            'departmentId' => ['required', 'string'],
            'priority' => ['required', Rule::in(['Low', 'Medium', 'High'])],
            'audience' => ['required', Rule::in(['all', 'auditors', 'auditees', 'specific', 'atl', 'everyone'])],
            'who' => ['sometimes', 'required', 'string', 'max:2000'],
            'recipientIds' => ['required', 'array', 'min:1'],
            'recipientIds.*' => ['required', 'string', 'distinct', 'regex:/^[a-f0-9]{24}$/'],
            'what' => ['required', 'string', 'max:2000'],
            'noSchedule' => ['required', 'boolean'],
            'startDate' => ['exclude_if:noSchedule,true', 'required', 'date_format:Y-m-d'],
            'startTime' => ['exclude_if:noSchedule,true', 'required', 'date_format:H:i'],
            'endDate' => ['exclude_if:noSchedule,true', 'nullable', 'date_format:Y-m-d', 'after_or_equal:startDate'],
            'endTime' => ['exclude_if:noSchedule,true', 'nullable', 'date_format:H:i'],
            'locationType' => ['required', Rule::in(['Physical Location', 'Online Meeting', 'Hybrid', 'CompliTrack Portal', 'Not Applicable'])],
            'location' => ['exclude_if:locationType,Not Applicable', 'nullable', 'string', 'max:500'],
            'how' => ['required', 'string', 'max:2000'],
        ]);
        $when = 'No specific schedule';
        if (! $data['noSchedule']) {
            $start = $data['startDate'].' '.$data['startTime'];
            $when = date('F j, Y, g:i A', strtotime($start));
            if (! empty($data['endDate']) || ! empty($data['endTime'])) {
                $endDate = $data['endDate'] ?? $data['startDate'];
                $end = $endDate.' '.($data['endTime'] ?? '23:59');
                if ($end < $start) {
                    throw ValidationException::withMessages(['endTime' => 'The end must be on or after the start.']);
                }
                $when .= ' – '.date(empty($data['endTime']) ? 'F j, Y' : 'F j, Y, g:i A', strtotime($end));
            }
        }

        $actor = $request->user();
        $all = $data['departmentId'] === 'all';
        abort_if($all && (int) $actor->roleId !== 0, 403);
        abort_if(! $all && in_array($data['audience'], ['atl', 'everyone'], true), 403);
        $departments = $this->departments($actor);
        if (! $all) {
            $departments = $departments->filter(fn ($d) => (string) $d->getKey() === $data['departmentId']);
            abort_if($departments->isEmpty(), 404);
        }
        $department = $all ? 'All Departments/Offices' : $departments->first()->departmentName;
        $id = new ObjectId(substr(hash('sha256', $actor->getKey().':'.$data['submissionId']), 0, 24));
        sort($data['recipientIds']);
        $fingerprint = hash('sha256', json_encode($data, JSON_THROW_ON_ERROR));
        $db = DB::connection('mongodb')->getMongoDB();
        $dispatches = $db->selectCollection('notificationBroadcasts');
        $existing = $dispatches->findOne(['_id' => $id]);
        $result = ['recipientCount' => count($data['recipientIds']), 'departmentName' => $department];
        if ($existing) {
            abort_if($existing['fingerprint'] !== $fingerprint, 409, 'This submission already belongs to another announcement.');
            if ($existing['complete'] ?? false) {
                return response()->json($this->receipt($result, $existing['queuedPushCount'] ?? null));
            }
        }

        $users = $data['audience'] === 'everyone'
            ? $this->allUsers($actor)
            : $this->recipients($actor, $departments);
        if ($all && in_array($data['audience'], ['atl', 'specific'], true)) {
            $users = $users->concat($this->atlAdmins($actor));
        }
        $users = match ($data['audience']) {
            'atl' => $users->where('roleId', 1),
            'auditors' => $users->where('roleId', 2),
            'auditees' => $users->where('roleId', 3),
            'specific' => $users->filter(fn ($u) => in_array((string) $u->getKey(), $data['recipientIds'], true)),
            default => $users,
        };
        $ids = $users->map(fn ($u) => (string) $u->getKey())->values()->all();
        sort($ids);
        if ($ids !== $data['recipientIds']) {
            throw ValidationException::withMessages(['recipientIds' => 'Eligible recipients have changed. Review the refreshed selection before sending.']);
        }
        $who = match ($data['audience']) {
            'atl' => 'All ATL Admins',
            'everyone' => 'All Users',
            'auditors' => 'All active auditors', 'auditees' => 'All active auditees',
            'specific' => count($ids).' selected active '.(count($ids) === 1 ? 'user' : 'users'),
            default => 'All active auditors and auditees',
        };
        $details = [
            'who' => ($data['who'] ?? $who).' · '.$department, 'what' => $data['what'], 'when' => $when,
            'where' => $data['locationType'].(filled($data['location'] ?? null) ? ' · '.$data['location'] : ''),
            'how' => $data['how'],
        ];
        $announcement = [
            'departmentId' => $data['departmentId'], 'department' => $department,
            'priority' => $data['priority'], 'sender' => $actor->fullName,
            'senderRole' => (int) $actor->roleId, 'details' => $details,
        ];
        $labels = ['who' => 'Recipients', 'what' => 'Announcement', 'when' => 'Schedule', 'where' => 'Location', 'how' => 'Instructions'];
        $message = collect($details)->map(fn ($value, $key) => $labels[$key].': '.$value)->implode("\n");
        $dispatch = $dispatches->findOneAndUpdate(['_id' => $id], ['$setOnInsert' => [
            'fingerprint' => $fingerprint, 'form' => $data, 'senderId' => MongoId::parse((string) $actor->getKey()),
            'recipientRoles' => $users->pluck('roleId')->unique()->values()->all(),
            'sentAt' => new UTCDateTime(), 'announcement' => $announcement, 'message' => $message,
        ]], ['upsert' => true, 'returnDocument' => \MongoDB\Operation\FindOneAndUpdate::RETURN_DOCUMENT_AFTER]);
        abort_if($dispatch['fingerprint'] !== $fingerprint, 409, 'This submission already belongs to another announcement.');
        $writes = [];
        foreach ($ids as $recipientId) {
            $noticeId = new ObjectId(substr(hash('sha256', $id.':'.$recipientId), 0, 24));
            $writes[] = ['updateOne' => [['_id' => $noticeId], ['$setOnInsert' => [
                'recipientUserId' => new ObjectId($recipientId), 'senderUserId' => $dispatch['senderId'],
                'broadcastId' => $id, 'type' => 'admin_broadcast', 'title' => $data['title'],
                'message' => $dispatch['message'], 'announcement' => $dispatch['announcement'],
                'createdAt' => $dispatch['sentAt'], 'sentAt' => $dispatch['sentAt'], 'isRead' => false,
            ]], ['upsert' => true]]];
        }
        $resultingWrites = $db->selectCollection('notifications')->bulkWrite($writes);

        // Bulk upserts bypass Eloquent's created event. The operation index
        // identifies newly inserted notices without replaying existing pushes.
        $queued = $resultingWrites->getUpsertedCount() === count($ids) ? 0 : null;
        foreach ($resultingWrites->getUpsertedIds() as $index => $noticeId) {
            $devices = $this->notifications->queuePush((string) $noticeId, $ids[$index]);
            $queued = $queued === null || $devices === null ? null : $queued + $devices;
        }

        $this->logs->record($request, 'Sent broadcast notification', 'notification', $id,
            details: ['recipientCount' => count($ids)], entryId: $id);
        $dispatches->updateOne(['_id' => $id], ['$set' => ['complete' => true, 'queuedPushCount' => $queued]]);

        return response()->json($this->receipt($result, $queued), 201);
    }
}
