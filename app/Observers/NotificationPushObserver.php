<?php

namespace App\Observers;

use App\Models\Notification;
use App\Services\NotificationDispatchService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;

class NotificationPushObserver implements ShouldHandleEventsAfterCommit
{
    public function created(Notification $notification): void
    {
        $recipientId = $notification->recipientUserId;
        if (! $recipientId || $notification->isRead || $notification->isCleared) {
            return;
        }

        app(NotificationDispatchService::class)->queuePush((string) $notification->getKey(), $recipientId);
    }
}
