<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class IqaCluster extends Model
{
    protected $connection = 'mongodb';
    protected $collection = 'iqa_clusters';
    protected $guarded = ['_id'];
    public const CREATED_AT = 'createdAt';
    public const UPDATED_AT = 'updatedAt';
    protected $casts = ['isActive' => 'boolean'];
}
