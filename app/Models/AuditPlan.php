<?php

namespace App\Models;

use App\Casts\NullableObjectId;
use MongoDB\Laravel\Eloquent\Model;

/**
 * Independent Internal Quality Audit Plan (FM-USTP-007-2).
 * New plans live here; historical archive-embedded plans remain on ArchiveDocument.
 */
class AuditPlan extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'audit_plans';
    public const CREATED_AT = 'createdAt';
    public const UPDATED_AT = 'updatedAt';

    protected $guarded = ['_id'];

    protected $casts = [
        'createdBy' => NullableObjectId::class,
        'preparedBy' => NullableObjectId::class,
        'submittedBy' => NullableObjectId::class,
        'approvedBy' => NullableObjectId::class,
        'legacyArchiveId' => NullableObjectId::class,
        'finalizedArchiveId' => NullableObjectId::class,
        'version' => 'integer',
    ];

    /** Nested plan payload matching the legacy ArchiveDocument.auditPlan shape used by the UI. */
    public function planPayload(): array
    {
        return array_filter([
            'status' => $this->status,
            'version' => (int) ($this->version ?? 0),
            'header' => $this->header ?? [],
            'history' => $this->history ?? [],
            'preparedBy' => $this->preparedBy,
            'updatedAt' => $this->updatedAt instanceof \DateTimeInterface
                ? \Illuminate\Support\Carbon::instance($this->updatedAt)->utc()->toIso8601String()
                : ($this->attributes['updatedAt'] ?? null),
            'submittedBy' => $this->submittedBy,
            'submittedAt' => $this->submittedAt,
            'approvedBy' => $this->approvedBy,
            'approvedAt' => $this->approvedAt,
            'generationStatus' => $this->generationStatus,
            'generationError' => $this->generationError,
        ], fn ($value) => $value !== null);
    }
}
