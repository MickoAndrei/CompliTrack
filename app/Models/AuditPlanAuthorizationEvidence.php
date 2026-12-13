<?php

namespace App\Models;

use App\Casts\NullableObjectId;
use MongoDB\Laravel\Eloquent\Model;

class AuditPlanAuthorizationEvidence extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'audit_plan_authorization_evidence';
    public const CREATED_AT = 'createdAt';
    public const UPDATED_AT = null;

    protected $guarded = ['_id'];

    protected $casts = [
        'planDocumentId' => NullableObjectId::class,
        'evidenceDocumentId' => NullableObjectId::class,
        'issuerOrganizationId' => NullableObjectId::class,
        'recordedByUserId' => NullableObjectId::class,
        'verifiedByUserId' => NullableObjectId::class,
        'planVersion' => 'integer',
        'evidenceVersion' => 'integer',
    ];
}
