<?php

namespace App\Models;

use App\Casts\NullableObjectId;
use MongoDB\Laravel\Eloquent\Model;

class AuditCycle extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'audit_cycles';
    public const CREATED_AT = 'createdAt';
    public const UPDATED_AT = 'updatedAt';
    protected $guarded = ['_id'];
    protected $casts = ['sourcePlanId' => NullableObjectId::class, 'createdBy' => NullableObjectId::class];
}
