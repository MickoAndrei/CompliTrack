<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;
use App\Casts\NullableObjectId;

class ArchiveDocument extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'archive_documents';
    public const CREATED_AT = 'createdAt';
    public const UPDATED_AT = 'updatedAt';

    protected $fillable = [
        'fileCode', 'originalName', 'encryptedPath', 'mimeType', 'fileSize',
        'checksum', 'departmentId', 'uploadedByUserId', 'referenceStandard',
        'tags', 'isEncrypted', 'encryptionIv', 'encryptionTag', 'encryptionKeyId', 'auditId', 'requestId',
        'collegeId', 'ownershipVerified', 'recordType', 'title', 'description', 'categoryId',
        'documentReference', 'physicalLocation', 'signatureRequired', 'signatureStatus',
        'visibility', 'accessUserIds', 'downloadAllowed', 'copyAuthorized', 'sharedAuditIds',
        'versionGroupId', 'versionNumber', 'previousVersionId', 'qmsSchemaVersion',
        'documentClass', 'revisionKind', 'revisionState', 'effectiveFrom', 'effectiveUntil', 'repositoryArea', 'referenceKind',
        'sourceMetadata', 'externalReferenceRegistration',
    ];

    protected $hidden = ['encryptedPath', 'encryptionIv', 'encryptionTag', 'encryptionKeyId', 'onlyofficeWorkspace', 'onlyofficeRevision', 'onlyofficeSave', 'responsibilityGrants'];

    protected $casts = [
        'departmentId' => NullableObjectId::class,
        'uploadedByUserId' => NullableObjectId::class,
        'collegeId' => NullableObjectId::class,
        'categoryId' => NullableObjectId::class,
        'versionGroupId' => NullableObjectId::class,
        'previousVersionId' => NullableObjectId::class,
        'isEncrypted' => 'boolean',
    ];
}
