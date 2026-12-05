<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/** Unverified, append-only designation metadata; never grants a responsibility. */
class DesignationReference extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'designation_references';
    public const CREATED_AT = 'createdAt';
    public const UPDATED_AT = null;

    protected $fillable = [
        'referenceNumber', 'title', 'documentId', 'revisionId', 'issuerLevel', 'issuerId',
        'personId', 'responsibility', 'authorizedScopes', 'effectiveDate', 'expirationDate',
        'verificationStatus', 'recordedBy', 'clusterId', 'crossClusterIds', 'crossClusterReference',
    ];
}
