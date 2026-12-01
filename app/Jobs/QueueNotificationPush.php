<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\PushDevice;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class QueueNotificationPush implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $notificationId) {}

    public function handle(): void
    {
        $notification = Notification::query()->find($this->notificationId);
        if (! config('services.fcm.enabled') || ! $notification?->user?->is_active || $notification->scheduled_for?->isFuture()) {
            return;
        }

        foreach (PushDevice::query()->where('user_id', $notification->user_id)->select('id')->lazyById() as $device) {
            SendNotificationPush::dispatch($this->notificationId, $device->id);
        }
    }
}
