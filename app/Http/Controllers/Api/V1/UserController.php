<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Exceptions\AccountSetupDeliveryException;
use App\Models\Department;
use App\Models\User;
use App\Models\Audit;
use App\Models\College;
use App\Services\UserOrganization;
use App\Services\UserManagementPresenter;
use App\Services\UserCreationAttempt;
use App\Services\AuditLogService;
use App\Services\CounterService;
use App\Services\PasswordResetService;
use App\Services\RoleScopeService;
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use MongoDB\BSON\ObjectId;

class UserController extends Controller
{
    public function __construct(
        private readonly RoleScopeService $scopes,
        private readonly CounterService $counters,
        private readonly AuditLogService $auditLogs,
        private readonly PasswordResetService $passwordResets,
    ) {}

    public function index(Request $request)
    {
        $request->validate(['roleId' => 'sometimes|integer|between:0,3', 'departmentId' => 'sometimes|nullable|string|regex:/^[a-f0-9]{24}$/i',
            'responsibility' => 'sometimes|nullable|string|in:'.implode(',', config('qms.responsibilities')),
            'status' => 'sometimes|nullable|in:active,inactive', 'search' => 'sometimes|nullable|string|max:255',
            'sortBy' => 'sometimes|in:fullName,createdAt', 'sortDirection' => 'sometimes|in:asc,desc',
            'includeOptions' => 'sometimes|boolean', 'includeSummary' => 'sometimes|boolean']);
        $management = $request->boolean('management');
        abort_if($management && (int) $request->user()->roleId !== 0, 403);
        // Management is restricted to Super Admin, whose user scope is the whole collection.
        // Keep these statistics live; never share a cached directory response across scopes.
        $summary = $management ? app(UserManagementPresenter::class)->summary() : null;
        $query = $this->scopes->users($request->user());
        if ($request->filled('roleId')) {
            $query->where('roleId', (int) $request->query('roleId'));
        }
        if ($request->filled('departmentId')) {
            $values = [MongoId::parse($request->query('departmentId')), $request->query('departmentId')];
            $query->where(fn ($q) => $q->whereIn('departmentId', $values)->orWhereIn('archiveUnitIds', $values)->orWhereIn('assignedDepartmentIds', $values));
        }
        if ($request->filled('responsibility')) {
            $query->where('archiveResponsibility', $request->query('responsibility'));
        }
        if ($request->filled('status')) {
            $query->where('isActive', $request->query('status') === 'active');
        }

        if ($request->filled('search')) {
            $search = trim((string) $request->query('search'));
            $query->where(function ($query) use ($search) {
                $query->where('fullName', 'regex', '/'.preg_quote($search, '/').'/i')
                    ->orWhere('email', 'regex', '/'.preg_quote($search, '/').'/i')
                    ->orWhere('userCode', 'regex', '/'.preg_quote($search, '/').'/i');
            });
        }

        $filtered = collect(['roleId', 'departmentId', 'responsibility', 'status', 'search'])
            ->contains(fn ($field) => $request->filled($field));
        $directorySummary = ! $management && $request->boolean('includeSummary') ? [
            'total' => (clone $query)->count(),
            'active' => (clone $query)->where('isActive', true)->count(),
            'inactive' => (clone $query)->where('isActive', false)->count(),
        ] : null;
        $page = $query->orderBy($request->query('sortBy', 'fullName'), $request->query('sortDirection', 'asc'))
            ->orderBy('_id')
            ->paginate(min(max((int) $request->query('perPage', 20), 1), 100),
                total: $management && !$filtered ? $summary['total'] : ($directorySummary['total'] ?? null));

        return response()->json([
            'data' => $this->serializeUsers($page->items()),
            'meta' => [
                'currentPage' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => $page->lastPage(),
            ],
            ...($management ? ['summary' => $summary] : []),
            ...($directorySummary !== null ? ['summary' => $directorySummary] : []),
            ...($management && $request->boolean('includeOptions', true)
                ? ['options' => app(UserManagementPresenter::class)->options()] : []),
        ]);
    }

    private function isStoredAsActive(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
    }

    public function auditees(Request $request)
    {
        $request->query->set('roleId', '3');

        return $this->index($request);
    }

    public function options(Request $request)
    {
        abort_unless((int) $request->user()->roleId === 0, 403);

        return response()->json(['options' => app(UserManagementPresenter::class)->options()]);
    }

    public function checkEmail(Request $request)
    {
        $email = strtolower(trim((string) $request->input('email', '')));
        if ($email === '') {
            return response()->json(['code' => 'EMAIL_REQUIRED', 'message' => 'Please enter an email address.'], 422);
        }
        if (! validator(['email' => $email], ['email' => ['email', 'max:255']])->passes()) {
            return response()->json(['code' => 'EMAIL_INVALID_FORMAT', 'message' => 'Please enter a valid email address.'], 422);
        }
        if (User::where('email', 'regex', '/^'.preg_quote($email, '/').'$/i')->exists()) {
            return $this->duplicateEmailResponse();
        }

        return response()->json(['code' => 'EMAIL_EXISTENCE_UNCONFIRMED', 'message' => 'Email is available for registration.']);
    }

    public function store(Request $request)
    {
        if (!config('organization.institutionalGovernanceEnabled')) { $request->replace($request->except(['designationEffectiveDate', 'designationExpirationDate'])); }
        $request->merge(['email' => strtolower(trim((string) $request->input('email', '')))]);
        $attempt = new UserCreationAttempt($request);
        if ($committed = $attempt->committedUser()) return $this->creationResponse($committed, true);
        $emailCheck = $this->checkEmail($request);
        if ($emailCheck->getStatusCode() !== 200) return $emailCheck;
        $data = $request->validate([
            'fullName' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'roleId' => ['required', 'integer', 'between:0,3'],
            'departmentId' => ['nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'assignedDepartmentIds' => ['sometimes', 'array'],
            'assignedDepartmentIds.*' => ['string', 'regex:/^[a-f0-9]{24}$/'],
            'officeName' => ['nullable', 'string', 'max:255'],
            'designationReference' => ['prohibited'],
            'issuingAuthority' => ['prohibited'],
            'designationEffectiveDate' => ['nullable', 'date_format:Y-m-d'],
            'designationExpirationDate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:designationEffectiveDate'],
            'isActive' => ['prohibited'],
            ...$this->organizationRules(),
        ]);

        $email = $data['email']; // Normalized and checked by checkEmail above.

        $actor = $request->user();
        $roleId = (int) $data['roleId'];
        $organization = array_merge($this->organizationInput($request, $roleId, $data), $this->administrativeInput($request, $roleId, $data));
        $data = array_merge($data, $organization);
        if ($roleId === 0) {
            $data['isActive'] = true;
        }
        if ((int) $actor->roleId === 1 && ! in_array($roleId, [2, 3], true)) {
            abort(403, 'Admins may only create auditors and auditees.');
        }
        $departmentId = isset($data['departmentId'])
            ? MongoId::parse($data['departmentId'], 'departmentId')
            : null;
        $collegeRole = $this->isCollegeResponsibility($data['archiveResponsibility'] ?? null);
        $this->validateDepartmentAssignment($actor, $roleId, $departmentId, $data['assignedDepartmentIds'] ?? [], $collegeRole, $data['archiveCollegeIds'] ?? []);
        if ($roleId !== 0 && ! $departmentId && !$collegeRole && !($roleId === 1 && !empty($data['administrativeScopes']))) {
            return response()->json(['message' => 'A department is required for this role.'], 422);
        }

        $prefix = [0 => 'SA', 1 => 'ADM', 2 => 'AUD', 3 => 'ATE'][$roleId];
        $mailSubmitted = false;
        $preparedResponse = null;
        try {
            return DB::connection('mongodb')->transaction(function () use ($request, $prefix, $data, $email, $roleId, $departmentId, $organization, $attempt, &$mailSubmitted, &$preparedResponse) {
                $user = new User();
                $user->forceFill([
                    ...$attempt->attributes(),
                    'userCode' => $this->counters->next($prefix),
                    'fullName' => trim($data['fullName']),
                    'email' => $email,
                    'password' => Str::random(48), // The User model hashes using the configured password policy.
                    'passwordChangeRequired' => true,
                    'roleId' => $roleId,
                    'roleSlug' => [0 => 'super_admin', 1 => 'admin', 2 => 'auditor', 3 => 'auditee'][$roleId],
                    'departmentId' => $departmentId,
                    'assignedDepartmentIds' => array_map(
                        static fn (string $id) => MongoId::parse($id, 'assignedDepartmentIds'),
                        $data['assignedDepartmentIds'] ?? [],
                    ),
                    'officeName' => $data['officeName'] ?? null,
                    'designationEffectiveDate' => $data['designationEffectiveDate'] ?? null,
                    'designationExpirationDate' => $data['designationExpirationDate'] ?? null,
                    'isActive' => true,
                    ...$organization,
                ])->save();

                $this->auditLogs->record($request, 'Created user', 'user', $user->getKey());
                // Prepare the response before submitting mail so presentation errors also abort creation.
                $preparedResponse = $this->creationResponse($user);
                $this->passwordResets->send($user, null, true);
                $mailSubmitted = true;

                return $preparedResponse;
            });
        } catch (AccountSetupDeliveryException $exception) {
            \Log::warning('Account creation rolled back because setup email submission failed.', ['exception_type' => get_class($exception->getPrevious())]);
            return response()->json(['code' => 'INVITATION_DELIVERY_FAILED',
                'message' => 'The setup email could not be sent. The account was not created. Please try again.'], 503);
        } catch (\Throwable $exception) {
            $outcomeUnknown = $mailSubmitted || ($exception instanceof \MongoDB\Driver\Exception\RuntimeException
                && ($exception->hasErrorLabel('TransientTransactionError') || in_array($exception->getCode(), [112, 244, 251], true)));
            // An error after commit must not be presented as failed creation. Read the same write's identity.
            try {
                if ($committed = $attempt->committedUser()) return $preparedResponse ?? $this->creationResponse($committed, true);
                // A competing transaction may surface as WriteConflict rather than duplicate-key.
                if ($existing = User::where('email', 'regex', '/^'.preg_quote($email, '/').'$/i')->first()) {
                    if ((string) $existing->getKey() === (string) $attempt->id) return $this->creationResponse($attempt->committedUser(), true);
                    return $this->duplicateEmailResponse();
                }
            } catch (\Throwable $recoveryException) {
                $outcomeUnknown = true; // The outcome could not be read; never claim rollback was confirmed.
            }
            report($exception);
            return response()->json($outcomeUnknown ? [
                'code' => 'CREATION_OUTCOME_UNKNOWN',
                'message' => 'Account creation could not be confirmed. Retry the same submission to check its result before starting another account.',
            ] : [
                'code' => 'USER_CREATION_FAILED',
                'message' => 'The account was not created. Please try again.',
            ], 503);
        }
    }

    private function duplicateEmailResponse()
    {
        $message = 'An account with this email address already exists in CompliTrack. Please use a different email address or manage the existing account.';
        return response()->json(['code' => 'EMAIL_ALREADY_REGISTERED', 'message' => $message, 'errors' => ['email' => [$message]]], 409);
    }

    private function creationResponse(User $user, bool $replayed = false)
    {
        return response()->json(['data' => $this->serialize($user), 'setupEmailSent' => true,
            'code' => $replayed ? 'USER_CREATION_CONFIRMED' : 'SETUP_EMAIL_SUBMITTED',
            'message' => $replayed ? 'The original user creation succeeded. No additional account or setup email was created.'
                : 'User created. The account setup email was submitted for delivery.'], 201);
    }

    public function show(Request $request, string $id)
    {
        $user = $this->scopes->users($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();

        $details = (int) $request->user()->roleId === 0 ? app(UserManagementPresenter::class)->details($user) : [];
        return response()->json(['data' => array_merge($this->serialize($user), $details)]);
    }

    public function update(Request $request, string $id)
    {
        if (!config('organization.institutionalGovernanceEnabled')) { $request->replace($request->except(['designationEffectiveDate', 'designationExpirationDate'])); }
        if (array_key_exists('isActive', $request->all())) {
            throw ValidationException::withMessages(['isActive' => 'Use the dedicated account activation or deactivation action.']);
        }
        $user = $this->scopes->users($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
        $data = $request->validate([
            'fullName' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255'],
            'roleId' => ['sometimes', 'required', 'integer', 'between:0,3'],
            'departmentId' => ['sometimes', 'nullable', 'string', 'regex:/^[a-f0-9]{24}$/'],
            'assignedDepartmentIds' => ['sometimes', 'array'],
            'assignedDepartmentIds.*' => ['string', 'regex:/^[a-f0-9]{24}$/'],
            'officeName' => ['sometimes', 'nullable', 'string', 'max:255'],
            'designationReference' => ['prohibited'],
            'issuingAuthority' => ['prohibited'],
            'designationEffectiveDate' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'designationExpirationDate' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'isActive' => ['prohibited'],
            ...$this->organizationRules(),
        ]);

        unset($data['designationReference'], $data['issuingAuthority']); // Preserve legacy unverified references.

        if (!config('organization.institutionalGovernanceEnabled')) { unset($data['designationEffectiveDate'], $data['designationExpirationDate']); }
        $effective = array_key_exists('designationEffectiveDate', $data) ? $data['designationEffectiveDate'] : $user->designationEffectiveDate;
        $expires = array_key_exists('designationExpirationDate', $data) ? $data['designationExpirationDate'] : $user->designationExpirationDate;
        if (config('organization.institutionalGovernanceEnabled') && $effective && $expires && $expires < $effective) {
            throw ValidationException::withMessages(['designationExpirationDate' => 'Expiration must be on or after the effective date.']);
        }

        if ($this->isAuditTeamLeader($user) && ((isset($data['roleId']) && (int) $data['roleId'] !== 1)
            || (array_key_exists('departmentId', $data) && (string) $data['departmentId'] !== (string) $user->departmentId)
            || (isset($data['assignedDepartmentIds']) && array_map('strval', $data['assignedDepartmentIds']) !== array_map('strval', $user->assignedDepartmentIds ?? [])))) {
            abort(422, 'Preserve the existing Admin / Audit Team Leader role and audit assignments.');
        }
        if ((int) $user->roleId === 0
            && (isset($data['roleId']) && (int) $data['roleId'] !== 0)) {
            return response()->json(['message' => 'Super admin accounts cannot be deactivated or demoted.'], 422);
        }
        if (isset($data['email'])) {
            $email = strtolower(trim($data['email']));
            if (User::where('email', 'regex', '/^'.preg_quote($email, '/').'$/i')->where('_id', '!=', $user->getKey())->exists()) {
                return $this->duplicateEmailResponse();
            }
            if ($email !== strtolower(trim((string) $user->email))) {
                $user->email_verified_at = null;
            }
            $data['email'] = $email;
        }

        $roleId = (int) ($data['roleId'] ?? $user->roleId);
        $organization = array_merge($this->organizationInput($request, $roleId, $data, $user), $this->administrativeInput($request, $roleId, $data, $user));
        foreach (['archiveResponsibility', 'archiveUnitIds', 'archiveCollegeIds', 'archiveCluster'] as $key) { unset($data[$key]); }
        $data = array_merge($data, $organization);
        $collegeRole = $this->isCollegeResponsibility(array_key_exists('archiveResponsibility', $data) ? $data['archiveResponsibility'] : $user->archiveResponsibility);
        if ((int) $request->user()->roleId === 1 && ! in_array($roleId, [2, 3], true)) {
            abort(403, 'Admins may only manage auditors and auditees.');
        }
        $departmentId = array_key_exists('departmentId', $data)
            ? ($data['departmentId'] ? MongoId::parse($data['departmentId'], 'departmentId') : null)
            : ($user->departmentId ? MongoId::parse((string) $user->departmentId, 'departmentId') : null);
        $assignedIds = $data['assignedDepartmentIds'] ?? ($user->assignedDepartmentIds ?? []);
        $scopeOnlyAdmin = $roleId === 1 && !empty($data['administrativeScopes'] ?? $user->administrativeScopes);
        abort_if(!$collegeRole && !$scopeOnlyAdmin && $roleId !== 0 && !$departmentId
            && ($roleId !== (int) $user->roleId || array_key_exists('departmentId', $data)), 422, 'A department is required for this role.');
        $oldAssignments = array_map('strval', $user->assignedDepartmentIds ?? []);
        $newAssignments = array_map('strval', $assignedIds);
        sort($oldAssignments); sort($newAssignments);
        // Unverified legacy ownership blocks new assignments, not unrelated account maintenance.
        if ($roleId !== (int) $user->roleId || (string) $departmentId !== (string) $user->departmentId || $oldAssignments !== $newAssignments) {
            $validationAssignments = $roleId === 2 && !array_key_exists('assignedDepartmentIds', $data) ? [] : $assignedIds;
            $this->validateDepartmentAssignment($request->user(), $roleId, $departmentId, $validationAssignments, $collegeRole, $data['archiveCollegeIds'] ?? $user->archiveCollegeIds ?? [],
                (int) $request->user()->roleId === 0 && $roleId === 2 && (int) $user->roleId === 2 ? $oldAssignments : []);
        }
        if ($collegeRole && $departmentId && $roleId !== 2 && ($data['archiveResponsibility'] ?? $user->archiveResponsibility) !== 'cluster_administrator') {
            $unit = Department::find($departmentId);
            abort_unless($unit && $unit->unitType === 'college_office' && in_array((string) $unit->collegeId, array_map('strval', $data['archiveCollegeIds'] ?? $user->archiveCollegeIds ?? []), true), 422,
                'College positions belong to a college, not an individual department.');
        }
        if ($roleId !== (int) $user->roleId) {
            $data['roleId'] = $roleId;
            $data['roleSlug'] = [0 => 'super_admin', 1 => 'admin', 2 => 'auditor', 3 => 'auditee'][$roleId];
        } else { unset($data['roleId']); }
        if (array_key_exists('departmentId', $data) && (string) $departmentId !== (string) $user->departmentId) {
            $data['departmentId'] = $departmentId;
        } else { unset($data['departmentId']); }
        if ($oldAssignments !== $newAssignments) {
            $data['assignedDepartmentIds'] = array_map(static fn ($value) => MongoId::parse((string) $value, 'assignedDepartmentIds'), $assignedIds);
        } else { unset($data['assignedDepartmentIds']); }
        $permissionsChanged = isset($data['roleId']) || array_key_exists('departmentId', $data) || isset($data['assignedDepartmentIds'])
            || array_key_exists('archiveResponsibility', $data) || array_key_exists('archiveUnitIds', $data) || array_key_exists('archiveCluster', $data) || array_key_exists('administrativeScopes', $data);
        try {
            $user->fill($data)->save();
        } catch (\MongoDB\Driver\Exception\BulkWriteException $exception) {
            if ($exception->getCode() !== 11000 || !isset($data['email'])
                || !User::where('email', 'regex', '/^'.preg_quote($data['email'], '/').'$/i')->where('_id', '!=', $user->getKey())->exists()) throw $exception;
            return $this->duplicateEmailResponse();
        }

        $this->auditLogs->record($request, $permissionsChanged ? 'Updated user permissions' : 'Updated user', 'user', $user->getKey());

        return response()->json(['data' => $this->serialize($user->fresh())]);
    }

    public function destroy(Request $request, string $id)
    {
        $user = $this->scopes->users($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
        $this->guardDeactivation($request, $user);
        $user->isActive = false;
        $user->save();
        $this->auditLogs->record($request, 'Deactivated user', 'user', $user->getKey());

        return response()->json(['message' => 'User deactivated.']);
    }

    public function reactivate(Request $request, string $id)
    {
        $user = $this->scopes->users($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
        $departmentIds = collect($user->assignedDepartmentIds ?? [])
            ->map(static fn ($departmentId) => (string) $departmentId)
            ->push((string) $user->departmentId)
            ->filter()
            ->unique()
            ->map(static fn (string $departmentId) => MongoId::parse($departmentId))
            ->all();
        $inactiveDepartments = $departmentIds === []
            ? collect()
            : Department::whereIn('_id', $departmentIds)->where('isActive', false)->pluck('departmentName');
        if ($inactiveDepartments->isNotEmpty()) {
            return response()->json([
                'message' => 'Reactivate the department'.($inactiveDepartments->count() > 1 ? 's' : '').' ('
                    .$inactiveDepartments->implode(', ').') before reactivating this user.',
            ], 422);
        }
        $user->isActive = true;
        $user->save();
        $this->auditLogs->record($request, 'Reactivated user', 'user', $user->getKey());

        return response()->json(['message' => 'User reactivated.']);
    }

    public function resetPassword(Request $request, string $id)
    {
        $user = $this->scopes->users($request->user())
            ->where('_id', MongoId::parse($id))
            ->firstOrFail();
        $invitation = (bool) $user->passwordChangeRequired && !$user->email_verified_at;
        $this->passwordResets->send($user, null, $invitation);
        $this->auditLogs->record($request, $invitation ? 'Sent account activation link' : 'Sent password reset link', 'user', $user->getKey());

        return response()->json(['message' => $invitation ? 'A new account activation link was sent.' : 'A password reset link was sent.']);
    }

    private function validateDepartmentAssignment(
        User $actor,
        int $roleId,
        ?ObjectId $departmentId,
        array $assignedDepartmentIds,
        bool $collegeRole = false,
        array $collegeIds = [],
        array $preservedLegacyAssignmentIds = [],
    ): void {
        if ($collegeRole && $departmentId && $roleId !== 2) {
            $unit = Department::find($departmentId);
            abort_unless($unit && $unit->unitType === 'college_office' && in_array((string) $unit->collegeId, array_map('strval', $collegeIds), true), 422,
                'College positions belong to a college, not an individual department.');
        }
        if ($roleId === 0) {
            return;
        }

        $ids = $assignedDepartmentIds;
        if ($roleId === 2 && $departmentId && $ids === []) {
            $ids = [(string) $departmentId];
        }

        if ($departmentId) {
            $ids[] = (string) $departmentId;
        }
        foreach (array_unique(array_map('strval', $ids)) as $id) {
            $objectId = MongoId::parse($id, 'assignedDepartmentIds');
            $department = Department::find($objectId);
            // A stale eligibility reference must not prevent correcting an auditor's home unit.
            // Retain existing legacy references for history; never accept a new one or a legacy home.
            if ($department && $department->unitType === 'legacy_unclassified'
                && $id !== (string) $departmentId && in_array($id, $preservedLegacyAssignmentIds, true)) {
                continue;
            }
            // Audit eligibility is separate from employment/organizational membership.
            // Super Admin may authorize an independent auditor to audit a verified office.
            $auditorOfficeTarget = $roleId === 2 && (int) $actor->roleId === 0 && $department
                && (!config('organization.institutionalGovernanceEnabled') || $department->ownershipVerified)
                && $id !== (string) $departmentId && in_array($id, array_map('strval', $assignedDepartmentIds), true);
            if (! $department || ! $department->isActive || $department->unitType === 'legacy_unclassified'
                || !app(\App\Services\OrganizationScope::class)->units()->where('_id', $objectId)->exists()
                || ($department->unitType === 'college_office' && $roleId !== 3 && !$auditorOfficeTarget && !($collegeRole && in_array((string) $department->collegeId, array_map('strval', $collegeIds), true)))
                || ((int) $actor->roleId === 1 && !app(\App\Services\OrganizationScope::class)->manages($actor, $objectId))) {
                abort(422, 'The selected department is unavailable or outside your scope.');
            }
        }
    }

    private function userRelations(array $users): array
    {
        $access = app(\App\Services\QmsArchiveAccess::class);
        $departmentIds = [];
        $collegeIds = [];
        $reviewerIds = [];
        foreach ($users as $user) {
            if ($user->departmentId) { $departmentIds[] = $user->departmentId; }
            array_push($departmentIds, ...$access->ids($user->archiveUnitIds ?? []));
            array_push($collegeIds, ...$access->ids($user->archiveCollegeIds ?? []));
            if ((int) $user->roleId === 1) {
                $reviewerIds[] = MongoId::parse((string) $user->getKey());
                $reviewerIds[] = (string) $user->getKey();
            }
        }
        $departments = $departmentIds ? Department::whereIn('_id', $departmentIds)->get(['departmentName']) : collect();
        $colleges = $collegeIds ? College::whereIn('_id', $collegeIds)->get(['collegeName']) : collect();
        $leaders = $reviewerIds ? Audit::whereIn('reviewerId', $reviewerIds)->pluck('reviewerId') : collect();

        return ['departments' => $departments->keyBy(fn ($unit) => (string) $unit->getKey()),
            'colleges' => $colleges->keyBy(fn ($college) => (string) $college->getKey()),
            'leaders' => array_fill_keys($leaders->map('strval')->all(), true)];
    }

    private function serializeUsers(array $users): array
    {
        $related = $this->userRelations($users);

        return array_map(fn (User $user) => $this->serialize($user, $related), $users);
    }

    private function serialize(User $user, ?array $related = null): array
    {
        $related ??= $this->userRelations([$user]);
        $data = $user->toArray();
        $data['_id'] = (string) $user->getKey();
        $data['roleSlug'] = $user->roleSlug ?? [0 => 'super_admin', 1 => 'admin', 2 => 'auditor', 3 => 'auditee'][(int) $user->roleId] ?? 'unknown';
        $data['isActive'] = (int) $user->roleId === 0 || $this->isStoredAsActive($user->getRawOriginal('isActive'));
        unset($data['id'], $data['password']);
        $department = $user->departmentId ? $related['departments']->get((string) $user->departmentId) : null;
        $data['departmentName'] = $department?->departmentName;
        $data['departmentId'] = $user->departmentId ? (string) $user->departmentId : null;
        $data['clusterName'] = $user->archiveCluster ? app(\App\Services\IqaClusterRegistry::class)->label($user->archiveCluster) : null;
        foreach (['assignedDepartmentIds', 'archiveUnitIds', 'archiveCollegeIds'] as $key) { $data[$key] = array_map('strval', $user->$key ?? []); }
        $access = app(\App\Services\QmsArchiveAccess::class);
        $unitIds = array_fill_keys(array_map('strval', $access->ids($user->archiveUnitIds ?? [])), true);
        $collegeIds = array_fill_keys(array_map('strval', $access->ids($user->archiveCollegeIds ?? [])), true);
        $data['organizationalUnits'] = $related['departments']->filter(fn ($unit, $id) => isset($unitIds[$id]))
            ->map(fn ($unit) => $unit->departmentName)->values()->all();
        $data['organizationalColleges'] = $related['colleges']->filter(fn ($college, $id) => isset($collegeIds[$id]))
            ->map(fn ($college) => $college->collegeName)->values()->all();
        $data['isAuditTeamLeader'] = (int) $user->roleId === 1 && isset($related['leaders'][(string) $user->getKey()]);
        $data['canDeactivate'] = (int) $user->roleId !== 0 && !$data['isAuditTeamLeader'];

        return $data;
    }

    private function organizationRules(): array
    {
        return ['administrativeScopes' => 'sometimes|array|max:100',
            'archiveCluster' => 'sometimes|nullable|string|max:100',
            'archiveResponsibility' => 'sometimes|nullable|string|in:'.implode(',', config('qms.responsibilities')),
            'archiveUnitIds' => 'sometimes|array|max:50', 'archiveUnitIds.*' => 'string|regex:/^[a-f0-9]{24}$/i|distinct',
            'archiveCollegeIds' => 'sometimes|array|max:20', 'archiveCollegeIds.*' => 'string|regex:/^[a-f0-9]{24}$/i|distinct'];
    }

    private function organizationInput(Request $request, int $role, array $data, ?User $user = null): array
    {
        $keys = ['archiveResponsibility', 'archiveUnitIds', 'archiveCollegeIds', 'archiveCluster'];
        $explicit = array_intersect($keys, array_keys($data)) !== [];
        abort_if($explicit && (int) $request->user()->roleId !== 0, 403, 'Only Super Admin may assign positions.');
        $changed = $user && $role !== (int) $user->roleId;
        foreach ($keys as $key) {
            if (array_key_exists($key, $data) && (in_array($key, ['archiveResponsibility', 'archiveCluster'], true)
                ? ($data[$key] ?: null) !== ($user?->$key ?: null)
                : array_map('strval', $data[$key]) !== array_map('strval', $user?->$key ?? []))) { $changed = true; }
        }
        if ($user && !$changed) { return []; } // Preserve unchanged legacy relationships during unrelated maintenance.
        if (!$explicit && !$changed) { return []; }
        return app(UserOrganization::class)->validate($role, array_key_exists('archiveResponsibility', $data) ? $data['archiveResponsibility'] : $user?->archiveResponsibility,
            $data['archiveUnitIds'] ?? $user?->archiveUnitIds ?? [], $data['archiveCollegeIds'] ?? $user?->archiveCollegeIds ?? [],
            array_key_exists('archiveCluster', $data) ? $data['archiveCluster'] : ($user?->archiveCluster ?: null));
    }

    private function administrativeInput(Request $request, int $role, array $data, ?User $user = null): array
    {
        if (array_key_exists('administrativeScopes', $data)) {
            abort_unless((int) $request->user()->roleId === 0, 403, 'Only Super Admin may assign administrative scopes.');
            abort_unless($role === 1, 422, 'Administrative scopes require the Admin role.');
            $responsibility = array_key_exists('archiveResponsibility', $data) ? $data['archiveResponsibility'] : $user?->archiveResponsibility;
            abort_if($data['administrativeScopes'] !== [] && $responsibility === 'cluster_administrator', 422,
                'Administrative access for a Cluster Administrator comes from the assigned IQA cluster.');
            return ['administrativeScopes' => app(\App\Services\OrganizationScope::class)->normalizeAdministrativeScopes($data['administrativeScopes'])];
        }
        return $user && $role !== 1 && (int) $user->roleId === 1 ? ['administrativeScopes' => []] : [];
    }

    private function isCollegeResponsibility(?string $responsibility): bool
    {
        return in_array($responsibility, ['college_dean', 'college_secretary', 'cluster_administrator'], true);
    }

    private function isAuditTeamLeader(User $user): bool
    {
        return (int) $user->roleId === 1 && Audit::whereIn('reviewerId', [MongoId::parse((string) $user->getKey()), (string) $user->getKey()])->exists();
    }

    private function guardDeactivation(Request $request, User $user): void
    {
        abort_if((string) $request->user()->getKey() === (string) $user->getKey(), 422, 'You cannot deactivate your current account.');
        // Existing policy protects every Super Admin, which also protects the last active Super Admin without a count race.
        abort_if((int) $user->roleId === 0, 422, 'Super Admin accounts cannot be deactivated or demoted.');
        abort_if($this->isAuditTeamLeader($user), 422, 'Preserve the existing Admin account serving as Audit Team Leader.');
    }


}
