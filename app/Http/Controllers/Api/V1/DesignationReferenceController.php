<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\{Campus, College, Department, DesignationReference, User};
use App\Services\{AuditLogService, OrganizationScope};
use App\Support\MongoId;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Metadata entered by ICT is not evidence of institutional authorization. */
class DesignationReferenceController extends Controller
{
    public function index(Request $request)
    {
        $data = $request->validate([
            'personId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'search' => 'nullable|string|max:100',
        ]);
        $query = DesignationReference::where('personId', $data['personId']);
        $search = trim($data['search'] ?? '');
        if ($search !== '') {
            $pattern = '/'.preg_quote($search, '/').'/i';
            $query->where(fn ($q) => $q->where('referenceNumber', 'regex', $pattern)->orWhere('title', 'regex', $pattern));
        }
        $records = $query->orderBy('createdAt', 'desc')->limit(20)->get([
            'referenceNumber', 'title', 'documentId', 'revisionId', 'issuerLevel', 'issuerId',
            'personId', 'responsibility', 'authorizedScopes', 'clusterId', 'crossClusterIds', 'crossClusterReference', 'effectiveDate', 'expirationDate', 'verificationStatus',
        ])->map(fn ($row) => [
            'id' => (string) $row->getKey(), 'referenceNumber' => $row->referenceNumber,
            'title' => $row->title, 'documentId' => $row->documentId, 'revisionId' => $row->revisionId,
            'issuerLevel' => $row->issuerLevel, 'issuerId' => $row->issuerId,
            'personId' => $row->personId, 'responsibility' => $row->responsibility,
            'effectiveDate' => $row->effectiveDate, 'expirationDate' => $row->expirationDate,
            'verificationStatus' => $row->verificationStatus, 'authorizedScopes' => $row->authorizedScopes,
            'clusterId' => $row->clusterId, 'clusterName' => app(\App\Services\IqaClusterRegistry::class)->label($row->clusterId),
            'crossClusterIds' => $row->crossClusterIds ?? [], 'crossClusterReference' => $row->crossClusterReference,
        ])->values();
        return response()->json(['data' => $records])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request)
    {
        abort_unless(config('organization.institutionalGovernanceEnabled'), 409, 'Deferred — Pending Institutional Validation.');
        $data = $request->validate([
            'referenceNumber' => 'required|string|max:100', 'title' => 'required|string|max:255',
            'documentId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'revisionId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'personId' => 'required|string|regex:/^[a-f0-9]{24}$/i',
            'issuerLevel' => 'required|in:university,campus,college,unit',
            'issuerId' => 'required|string|max:100',
            'responsibility' => 'required|in:atl,auditor,process_owner,document_controller',
            'authorizedScopes' => 'required|array|min:1|max:100',
            'effectiveDate' => 'required|date_format:Y-m-d',
            'expirationDate' => 'nullable|date_format:Y-m-d|after_or_equal:effectiveDate',
            'verificationStatus' => 'prohibited', 'verifiedBy' => 'prohibited', 'verifiedAt' => 'prohibited',
            'clusterId' => 'nullable|string|regex:/^[a-f0-9]{24}$/i',
            'crossClusterIds' => 'sometimes|array|max:20', 'crossClusterIds.*' => 'required|string|regex:/^[a-f0-9]{24}$/i|distinct',
            'crossClusterReference' => 'required_with:crossClusterIds|nullable|string|max:1000',
        ]);
        if (!User::where('_id', MongoId::parse($data['personId']))->exists()) {
            throw ValidationException::withMessages(['personId' => 'Select a registered personnel account.']);
        }
        $issuerClass = match ($data['issuerLevel']) {
            'campus' => Campus::class, 'college' => College::class, 'unit' => Department::class,
            default => null,
        };
        if ($issuerClass) {
            $issuer = $issuerClass::where('isActive', true)->find(MongoId::parse($data['issuerId'], 'issuerId'));
            if (!$issuer || ($data['issuerLevel'] === 'unit' && !in_array($issuer->unitType, ['office', 'college_office', 'system_office'], true))) {
                throw ValidationException::withMessages(['issuerId' => 'Select a registered active office or organization.']);
            }
        } elseif ($data['issuerId'] !== config('organization.universityKey')) {
            throw ValidationException::withMessages(['issuerId' => 'Select a registered university.']);
        }
        foreach (array_filter(array_merge([$data['clusterId'] ?? null], $data['crossClusterIds'] ?? [])) as $clusterId) {
            if (!app(\App\Services\IqaClusterRegistry::class)->cluster($clusterId)?->isActive) {
                throw ValidationException::withMessages(['clusterId' => 'Select active registered IQA clusters.']);
            }
        }
        if (!empty($data['clusterId'])) {
            $person = User::find(MongoId::parse($data['personId']));
            abort_unless(in_array($data['responsibility'], ['atl','auditor'], true)
                && (int) $person->roleId === ($data['responsibility'] === 'atl' ? 1 : 2), 422,
                'IQA team metadata must match the account capacity. It does not grant that role.');
        }
        // Organizational existence is not proof that an issuer has designation authority.
        $data['authorizedScopes'] = app(OrganizationScope::class)->normalizeAdministrativeScopes($data['authorizedScopes'], true);
        $data['verificationStatus'] = 'unverified';
        $data['recordedBy'] = (string) $request->user()->getKey();
        // These IDs are assertions from the submitted metadata. Do not query confidential QMS records.
        return \Illuminate\Support\Facades\DB::connection('mongodb')->transaction(function () use ($request, $data) {
        $record = DesignationReference::create($data);
        app(AuditLogService::class)->record($request, 'Recorded designation metadata', 'user', $data['personId']);
        return response()->json(['id' => (string) $record->getKey(), 'verificationStatus' => 'unverified',
            'message' => 'Metadata recorded without verifying document identity or designation authority.'], 201)
            ->header('Cache-Control', 'no-store');
        });
    }
}
