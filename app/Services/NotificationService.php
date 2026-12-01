<?php

namespace App\Services;

use App\Enums\NotificationType;
use App\Jobs\QueueNotificationPush;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Support\Carbon;

class NotificationService
{
    /**
     * Create an in-app notification and queue push delivery when enabled.
     */
    public function notify(User $user, NotificationType $type, string $title, ?string $body = null, array $data = [], ?Carbon $scheduledFor = null): Notification
    {
        $notification = $user->notifications()->create([
            'type' => $type->value,
            'title' => $title,
            'body' => $body,
            'data' => $data,
            'scheduled_for' => $scheduledFor,
            'read_at' => null,
        ]);

        if (config('services.fcm.enabled')) {
            QueueNotificationPush::dispatch($notification->getKey())
                ->delay($scheduledFor)
                ->afterCommit();
        }

        return $notification;
    }

    /**
     * Unread count, ignoring notifications scheduled for the future.
     */
    public function unreadCount(User $user): int
    {
        return $user->notifications()
            ->whereNull('read_at')
            ->where(function ($query): void {
                $query->whereNull('scheduled_for')->orWhere('scheduled_for', '<=', now());
            })
            ->count();
    }
}
