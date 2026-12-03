<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\RoleScopeService;
use App\Support\AuditLogFields;
use App\Support\MongoId;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    public function __construct(private readonly RoleScopeService $scopes) {}

    public function index(Request $request)
    {
        $query = $this->filteredQuery($request);

        $summary = null;
        if ($request->boolean('includeSummary')) {
            $summary = [
                'activities' => (clone $query)->count(),
                'security' => (clone $query)->whereRaw(AuditLogFields::technicalFilter('security'))->count(),
                'denied' => (clone $query)->where('outcome', 'denied')->count(),
            ];
        }

        $page = $this->orderedQuery($query, $request)->paginate(min(max((int) $request->query('perPage', 20), 1), 100));
        $data = collect($page->items())->map(fn (AuditLog $log) => $this->serialize($log));

        return response()->json([
            'data' => $data,
            'summary' => $summary,
            'meta' => [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => $page->lastPage(),
            ],
        ]);
    }

    private function filteredQuery(Request $request)
    {
        $request->validate([
            'category' => ['nullable', 'in:'.implode(',', AuditLogFields::CATEGORIES)],
            'outcome' => ['nullable', 'in:success,failed,denied'],
            'actor' => ['nullable', 'string', 'max:200'],
            'search' => ['nullable', 'string', 'max:200'],
            'action' => ['nullable', 'string', 'max:200'],
            'entityType' => ['nullable', 'string', 'max:100'],
            'userId' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/i'],
            'startDate' => ['nullable', 'date_format:Y-m-d'],
            'endDate' => ['nullable', 'date_format:Y-m-d', ...($request->filled('startDate') ? ['after_or_equal:startDate'] : [])],
        ]);
        $query = $this->scopes->auditLogs($request->user());

        if ($request->filled('category')) {
            $query->whereRaw(AuditLogFields::technicalFilter($request->query('category')));
        }
        if ($request->filled('outcome')) {
            $query->whereRaw(AuditLogFields::outcomeFilter($request->query('outcome')));
        }
        if ($request->filled('actor')) {
            $query->where('userName', 'regex', '/'.preg_quote(trim($request->query('actor')), '/').'/i');
        }

        foreach (['userId', 'action', 'entityType'] as $field) {
            if ($request->filled($field)) {
                $value = $request->query($field);
                if ($field === 'userId') {
                    $value = MongoId::parse((string) $value, $field);
                }
                $query->where($field, $value);
            }
        }
        if ($request->filled('search')) {
            $pattern = '/'.preg_quote(trim((string) $request->query('search')), '/').'/i';
            $query->where(function ($query) use ($pattern) {
                $query->where('action', 'regex', $pattern)
                    ->orWhere('userName', 'regex', $pattern);
            });
        }
        if ($request->filled('startDate')) {
            $query->where('createdAt', '>=', $request->date('startDate')->startOfDay());
        }
        if ($request->filled('endDate')) {
            $query->where('createdAt', '<', $request->date('endDate')->startOfDay()->addDay());
        }

        return $query;
    }

    private function orderedQuery($query, Request $request)
    {
        $sortableFields = ['createdAt', 'action', 'userName', 'entityType'];
        $sortBy = (string) $request->query('sortBy', 'createdAt');
        $direction = strtolower((string) $request->query('sortDirection', 'desc'));
        if (!in_array($sortBy, $sortableFields, true)) { $sortBy = 'createdAt'; }
        if (!in_array($direction, ['asc', 'desc'], true)) { $direction = 'desc'; }
        return $query->orderBy($sortBy, $direction)->orderBy('_id', $direction);
    }

    public function export(Request $request)
    {
        $query = $this->orderedQuery($this->filteredQuery($request), $request);
        app(\App\Services\AuditLogService::class)->record($request, 'Requested technical activity log export', 'security');
        $filters = json_encode($request->only(['category', 'outcome', 'actor', 'search', 'action', 'entityType', 'userId', 'startDate', 'endDate', 'sortBy', 'sortDirection']), JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        return response()->streamDownload(function () use ($query, $filters) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Event ID', 'Timestamp', 'Actor ID', 'Actor', 'Domain', 'Category', 'Action', 'Outcome', 'Target type', 'Target ID', 'Active filters']);
            foreach ($query->cursor() as $log) {
                $row = $this->serialize($log);
                $values = [$row['_id'], $row['createdAt'], $row['userId'], $row['userName'], $row['domain'], $row['category'], $row['action'], $row['outcome'], $row['entityType'], $row['entityId'], $filters];
                fputcsv($out, array_map([self::class, 'csvCell'], $values));
            }
            fclose($out);
        }, 'technical-activity-logs.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function csvCell(mixed $value): string
    {
        $text = (string) ($value ?? '');
        return preg_match('/^(?:[\p{Z}\s\x00-\x1f]*[=+@\-]|[\x09\x0a\x0d])/u', $text) ? "'".$text : $text;
    }

    public function show(Request $request, string $id)
    {
        $log = $this->scopes->auditLogs($request->user())->where('_id', MongoId::parse($id))->firstOrFail();

        return response()->json(['data' => $this->serialize($log)]);
    }

    private function serialize(AuditLog $log): array
    {
        // Only audit metadata is public to this authorized screen. Never expose
        // request payloads, headers, tokens, file paths or protected QMS content.
        return [
            '_id' => (string) $log->getKey(),
            'action' => $log->action,
            'userId' => $log->userId ? (string) $log->userId : null,
            'userName' => $log->userName ?? ($log->userId ? User::find($log->userId)?->fullName : null) ?? 'System',
            'entityType' => $log->entityType,
            'entityId' => $log->entityId ? (string) $log->entityId : null,
            'category' => AuditLogFields::category($log->action ?? '', $log->entityType ?? ''),
            'domain' => 'system',
            'outcome' => $log->outcome ?? 'success',
            'createdAt' => $log->createdAt,
            'ipAddress' => $log->ipAddress,
            'method' => $log->method,
        ];
    }
}
