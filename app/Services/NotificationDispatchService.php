<?php

namespace App\Services;

use App\Jobs\SendNotificationPush;
use MongoDB\BSON\UTCDateTime;
use Throwable;

class NotificationDispatchService
{
    public function persist(mixed $recipient, string $key, string $type, string $title, string $message, mixed $sender = null, mixed $check = null, ?string $destination = null): \App\Models\Notification
    {
        return \App\Models\Notification::firstOrCreate(['dedupeKey' => $key], [
            'recipientUserId' => $recipient, 'senderUserId' => $sender, 'relatedCheckId' => $check,
            'type' => $type, 'title' => $title, 'message' => $message, 'isRead' => false, 'destination' => $destination,
        ]);
    }

    public function queuePush(string $notificationId, string $recipientId): ?int
    {
        if (! FirebaseMessaging::enabled()) {
            return null;
        }

        $queued = 0;
        try {
            $installations = PushInstallations::collection()->find([
                'userId' => $recipientId,
                'expiresAt' => ['$gt' => new UTCDateTime()],
            ]);

            foreach ($installations as $installation) {
                SendNotificationPush::dispatch(
                    $notificationId,
                    $recipientId,
                    $installation['_id'],
                    $installation['sessionHash'],
                )->onQueue('push');
                $queued++;
            }
        } catch (Throwable $error) {
            report($error);
            return null;
        }

        return $queued;
    }
}
