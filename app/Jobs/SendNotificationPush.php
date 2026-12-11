<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\User;
use App\Services\FirebaseMessaging;
use App\Services\PushInstallations;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use MongoDB\BSON\UTCDateTime;

class SendNotificationPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [15, 60];

    public function __construct(
        public string $notificationId,
        public string $userId,
        public string $fid,
        public string $sessionHash,
    ) {}

    public function handle(FirebaseMessaging $messaging): void
    {
        if (! FirebaseMessaging::enabled()) {
            return;
        }

        $notification = Notification::find($this->notificationId);
        $recipient = User::find($this->userId);
        if (! $notification || $notification->recipientUserId !== $this->userId
            || $notification->isRead || $notification->isCleared
            || ! $recipient?->isActive) {
            return;
        }

        $filter = ['_id' => $this->fid, 'userId' => $this->userId, 'sessionHash' => $this->sessionHash];
        $collection = PushInstallations::collection();
        if ($collection->findOne($filter + ['expiresAt' => ['$gt' => new UTCDateTime()]])
            && ! $messaging->send($this->fid, $this->notificationId)) {
            $collection->deleteOne($filter);
        }
    }
}
