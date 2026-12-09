<?php

namespace App\Jobs;

use App\Models\Notification;
use App\Models\PushDevice;
use App\Services\FirebaseMessaging;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Kreait\Firebase\Exception\MessagingException;
use RuntimeException;

class SendNotificationPush implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(
        public readonly string $notificationId,
        public readonly int $deviceId,
    ) {}

    public function backoff(): array
    {
        return [60, 120, 240];
    }

    public function handle(FirebaseMessaging $messaging): void
    {
        $notification = Notification::query()->find($this->notificationId);
        if (! config('services.fcm.enabled') || ! $notification?->user?->is_active || $notification->scheduled_for?->isFuture()) {
            return;
        }

        $device = PushDevice::query()->where('user_id', $notification->user_id)->find($this->deviceId);
        if (! $device) {
            return;
        }

        try {
            $messaging->send($notification, $device->token);
        } catch (MessagingException $exception) {
            $this->handleMessagingFailure($device, $exception);
        }
    }

    private function handleMessagingFailure(PushDevice $device, MessagingException $exception): void
    {
        $fcmError = collect($exception->errors()['error']['details'] ?? [])
            ->firstWhere('@type', 'type.googleapis.com/google.firebase.fcm.v1.FcmError');
        if (($fcmError['errorCode'] ?? null) === 'UNREGISTERED') {
            PushDevice::query()->whereKey($device->id)
                ->where('user_id', $device->user_id)
                ->where('token', $device->getRawOriginal('token'))
                ->delete();

            return;
        }

        $cause = $exception->getPrevious();
        $response = $cause instanceof RequestException ? $cause->getResponse() : null;
        if ($response === null) {
            throw new RuntimeException('FCM push delivery failed before an HTTP response was received.');
        }

        $status = $response->getStatusCode();
        $failure = new RuntimeException("FCM push delivery failed (HTTP {$status}).");
        if ($status === 429 || $status >= 500) {
            $retryAfter = $response->getHeaderLine('Retry-After');
            if ($retryAfter && $this->attempts() < $this->tries) {
                $seconds = ctype_digit($retryAfter) ? (int) $retryAfter : strtotime($retryAfter) - time();
                $this->release(max($this->backoff()[$this->attempts() - 1], $seconds));

                return;
            }

            throw $failure;
        }

        $this->fail($failure);
    }
}
