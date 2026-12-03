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
            'personId', 'responsibility', 'effectiveDate', 'expirationDate', 'verificationStatus',
        ])->map(fn ($row) => [
            'id' => (string) $row->getKey(), 'referenceNumber' => $row->referenceNumber,
            'title' => $row->title, 'documentId' => $row->documentId, 'revisionId' => $row->revisionId,
            'issuerLevel' => $row->issuerLevel, 'issuerId' => $row->issuerId,
            'personId' => $row->personId, 'responsibility' => $row->responsibility,
            'effectiveDate' => $row->effectiveDate, 'expirationDate' => $row->expirationDate,
            'verificationStatus' => 'unverified',
        ])->values();
        return response()->json(['data' => $records])->header('Cache-Control', 'no-store');
    }

    public function store(Request $request)
    {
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
            'verificationStatus' => 'prohibited', 'verifiedBy' => 'prohibited',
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
            if (!$issuer || ($data['issuerLevel'] === 'unit' && !in_array($issuer->unitType, ['office', 'college_office'], true))) {
                throw ValidationException::withMessages(['issuerId' => 'Select a registered active office or organization.']);
            }
        } elseif ($data['issuerId'] !== config('organization.universityKey')) {
            throw ValidationException::withMessages(['issuerId' => 'Select a registered university.']);
        }
        // Organizational existence is not proof that an issuer has designation authority.
        $data['authorizedScopes'] = app(OrganizationScope::class)->normalizeAdministrativeScopes($data['authorizedScopes']);
        $data['verificationStatus'] = 'unverified';
        $data['recordedBy'] = (string) $request->user()->getKey();
        // These IDs are assertions from the submitted metadata. Do not query confidential QMS records.
        $record = DesignationReference::create($data);
        app(AuditLogService::class)->record($request, 'Recorded designation metadata', 'user', $data['personId']);
        return response()->json(['id' => (string) $record->getKey(), 'verificationStatus' => 'unverified',
            'message' => 'Metadata recorded without verifying document identity or designation authority.'], 201)
            ->header('Cache-Control', 'no-store');
    }
}
