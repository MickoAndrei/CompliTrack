<?php

namespace App\Models;

use MongoDB\Laravel\Eloquent\Model;

class NotificationBroadcast extends Model
{
    protected $connection = 'mongodb';

    protected $table = 'notificationBroadcasts';

    protected $casts = ['sentAt' => 'datetime'];
}
