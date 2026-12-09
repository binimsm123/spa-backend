<?php

use App\Enums\NotificationType;
use App\Jobs\QueueNotificationPush;
use App\Jobs\SendNotificationPush;
use App\Models\PushDevice;
use App\Models\User;
use App\Services\FirebaseMessaging;
use App\Services\NotificationService;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Bus;
use Psr\Http\Message\RequestInterface;

it('registers a device once and only lets its current owner remove it', function (): void {
    $first = User::factory()->create();
    $second = User::factory()->create();
    $url = '/api/v1/users/me/push-device';
    $data = ['fcm_token' => 'test-registration-token'];

    $this->putJson($url, $data)->assertUnauthorized();
    $this->actingAs($first, 'sanctum')->putJson($url, $data)->assertNoContent();
    $this->actingAs($second, 'sanctum')->putJson($url, $data)->assertNoContent();
    $this->actingAs($first, 'sanctum')->deleteJson($url, $data)->assertNoContent();

    $device = PushDevice::query()->sole();
    expect($device->user_id)->toBe($second->getKey())
        ->and($device->token)->toBe($data['fcm_token'])
        ->and($device->getRawOriginal('token'))->not->toBe($data['fcm_token']);

    $this->actingAs($second, 'sanctum')->deleteJson($url, $data)->assertNoContent();
    expect(PushDevice::query()->count())->toBe(0);
});

it('replaces the old registration without removing other devices or users’ tokens', function (): void {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    PushDevice::register($user->getKey(), 'old-token');
    PushDevice::register($user->getKey(), 'second-device');
    PushDevice::register($otherUser->getKey(), 'other-user-token');

    $this->actingAs($user, 'sanctum')->putJson('/api/v1/users/me/push-device', [
        'fcm_token' => 'new-token',
        'previous_fcm_token' => 'old-token',
    ])->assertNoContent();

    $this->putJson('/api/v1/users/me/push-device', [
        'fcm_token' => 'new-token',
        'previous_fcm_token' => 'other-user-token',
    ])->assertNoContent();

    expect(PushDevice::query()->where('user_id', $user->getKey())->get()->pluck('token')->sort()->values()->all())
        ->toBe(['new-token', 'second-device'])
        ->and(PushDevice::query()->where('user_id', $otherUser->getKey())->sole()->token)->toBe('other-user-token');
});

it('removes the signing-out device and preserves the user’s other devices', function (): void {
    [$user, $tokens] = registerCustomer();
    PushDevice::register($user->getKey(), 'signing-out-device');
    PushDevice::register($user->getKey(), 'another-device');

    $this->withToken($tokens['access_token'])->postJson('/api/v1/auth/logout', [
        'refresh_token' => $tokens['refresh_token'],
        'fcm_token' => 'signing-out-device',
    ])->assertOk();

    expect(PushDevice::query()->sole()->token)->toBe('another-device');
});

it('queues push after commit and respects a scheduled delivery time', function (): void {
    config(['services.fcm.enabled' => true]);
    Bus::fake();
    $user = User::factory()->create();
    $scheduled = now()->addMinutes(5);

    $notification = app(NotificationService::class)->notify(
        $user, NotificationType::Announcement, 'Scheduled notice', scheduledFor: $scheduled,
    );

    Bus::assertDispatched(QueueNotificationPush::class, fn ($job) => $job->notificationId === $notification->id
        && $job->delay === $scheduled && $job->afterCommit);
});

it('sends an FCM HTTP v1 request and removes an unregistered device', function (): void {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    openssl_pkey_export($key, $privateKey);

    config([
        'services.fcm.enabled' => true,
        'services.fcm.project_id' => 'test-project',
        'firebase.default' => 'app',
        'firebase.projects.app.credentials' => [
            'type' => 'service_account',
            'project_id' => 'sender-project',
            'client_email' => 'sender@example.test',
            'private_key' => $privateKey,
        ],
    ]);

    Bus::fake();
    $user = User::factory()->create(['is_active' => true]);
    PushDevice::register($user->getKey(), 'expired-token');
    $device = PushDevice::query()->sole();
    $notification = app(NotificationService::class)->notify($user, NotificationType::Announcement, 'Test notice');

    config(['firebase.projects.app.http_client_options.guzzle_middlewares' => [
        fn (callable $handler) => function (RequestInterface $request) use ($notification) {
            $message = json_decode((string) $request->getBody(), true, flags: JSON_THROW_ON_ERROR)['message'];

            expect($request->getMethod())->toBe('POST')
                ->and((string) $request->getUri())->toBe('https://fcm.googleapis.com/v1/projects/test-project/messages:send')
                ->and($message['token'])->toBe('expired-token')
                ->and($message['notification']['title'])->toBe('Test notice')
                ->and($message['data'])->toBe([
                    'notification_id' => $notification->id,
                    'type' => NotificationType::Announcement->value,
                ]);

            return Create::promiseFor(new Response(404, ['Content-Type' => 'application/json'], json_encode([
                'error' => ['details' => [[
                    '@type' => 'type.googleapis.com/google.firebase.fcm.v1.FcmError',
                    'errorCode' => 'UNREGISTERED',
                ]]],
            ], JSON_THROW_ON_ERROR)));
        },
    ]]);

    (new QueueNotificationPush($notification->id))->handle();
    Bus::assertDispatched(SendNotificationPush::class, fn ($job) => $job->deviceId === $device->id);

    (new SendNotificationPush($notification->id, $device->id))->handle(app(FirebaseMessaging::class));

    expect(PushDevice::query()->count())->toBe(0);
});
