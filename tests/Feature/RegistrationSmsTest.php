<?php

use App\Jobs\SendRegistrationSmsJob;
use App\Models\VerificationCode;
use App\Services\SparrowSmsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('queues a single registration SMS for phone-only requests during an active verification', function (): void {
    Queue::fake();
    $payload = ['mobile_number' => '+9779812345678'];

    $id = $this->postJson('/api/v1/auth/register', $payload)
        ->assertCreated()->json('data.verification_id');

    $this->travel(61)->seconds();
    $this->postJson('/api/v1/auth/register', $payload)
        ->assertCreated()->assertJsonPath('data.verification_id', $id);

    $this->assertDatabaseCount('verification_codes', 1);
    Queue::assertPushed(SendRegistrationSmsJob::class, 1);
    Queue::assertPushed(SendRegistrationSmsJob::class, fn ($job) => $job->verificationId === $id && $job->afterCommit);
    Http::assertNothingSent();
});

it('queues a new SMS when the previous verification has expired', function (): void {
    Queue::fake();
    $payload = ['mobile_number' => '+9779812345678'];
    $id = $this->postJson('/api/v1/auth/register', $payload)
        ->assertCreated()->json('data.verification_id');

    $this->travel(10)->minutes();
    $replacement = $this->postJson('/api/v1/auth/register', $payload)
        ->assertCreated()->json('data.verification_id');

    expect($replacement)->not->toBe($id);
    Queue::assertPushed(SendRegistrationSmsJob::class, 2);
});

it('reuses the replacement verification when the same resend is submitted again', function (): void {
    Queue::fake();
    $id = $this->postJson('/api/v1/auth/register', ['mobile_number' => '+9779812345678'])
        ->assertCreated()->json('data.verification_id');

    $this->travel(61)->seconds();
    $payload = ['verification_id' => $id];
    $replacement = $this->postJson('/api/v1/auth/verification/resend', $payload)
        ->assertOk()->json('data.verification_id');

    $this->postJson('/api/v1/auth/verification/resend', $payload)
        ->assertOk()->assertJsonPath('data.verification_id', $replacement);

    $this->assertDatabaseCount('verification_codes', 2);
    Queue::assertPushed(SendRegistrationSmsJob::class, 2);
});

it('never sends again when the same queued registration is processed twice', function (string $outcome, string $status, ?int $code): void {
    Queue::fake();
    config(['services.sparrow.endpoint' => 'https://test-sparrow.example/sms/']);
    Http::fake([
        'https://test-sparrow.example/*' => match ($outcome) {
            'timeout' => Http::failedConnection(),
            'server error' => Http::response(['response_code' => 200], 502),
            'rejected' => Http::response(['response_code' => $code], 403),
            default => Http::response(['response_code' => $code]),
        },
    ]);
    $id = $this->postJson('/api/v1/auth/register', ['mobile_number' => '+9779812345678'])
        ->assertCreated()->json('data.verification_id');

    $job = new SendRegistrationSmsJob($id);
    $sms = app(SparrowSmsService::class);
    $job->handle($sms);
    $job->handle($sms);

    Http::assertSentCount(1);
    $verification = VerificationCode::query()->findOrFail($id);
    expect($verification->sms_status)->toBe($status)
        ->and($verification->sms_provider_code)->toBe($code);
})->with([
    'accepted' => ['accepted', 'accepted', 200],
    'insufficient credits' => ['rejected', 'rejected', 1013],
    'timeout' => ['timeout', 'unknown', null],
    'server error' => ['server error', 'unknown', 200],
]);
