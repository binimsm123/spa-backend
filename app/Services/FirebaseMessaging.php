<?php

namespace App\Services;

use App\Models\Notification;
use Kreait\Firebase\Contract\Messaging;
use Kreait\Firebase\Messaging\CloudMessage;
use SensitiveParameter;

class FirebaseMessaging
{
    public function send(Notification $notification, #[SensitiveParameter] string $token): void
    {
        $message = CloudMessage::fromArray([
            'token' => $token,
            'notification' => array_filter([
                'title' => $notification->title,
                'body' => $notification->body,
            ], fn ($value) => $value !== null),
            'data' => [
                'notification_id' => (string) $notification->getKey(),
                'type' => (string) $notification->type,
            ],
        ]);

        app(Messaging::class)->send($message);
    }
}
