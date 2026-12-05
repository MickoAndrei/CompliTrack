<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

/** Append-only relationship assertions. ICT recording never verifies authority. */
class IqaClusterMembership extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'iqa_cluster_memberships';
    protected $guarded = ['_id'];
    public const CREATED_AT = 'createdAt';
    public const UPDATED_AT = null;
}
