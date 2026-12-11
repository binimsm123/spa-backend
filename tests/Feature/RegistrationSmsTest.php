<?php

use App\Jobs\SendRegistrationSmsJob;
use App\Models\VerificationCode;
use App\Services\SparrowSmsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

it('uses the same registration recipient for local and international input', function (): void {
    Queue::fake();
    $payload = ['mobile_number' => '+9779812345678'];

    $id = $this->postJson('/api/v1/auth/register', $payload)
        ->assertCreated()->json('data.verification_id');

    $replacement = $this->postJson('/api/v1/auth/register', ['mobile_number' => '9812345678'])
        ->assertCreated()->json('data.verification_id');

    expect($replacement)->not->toBe($id);
    $this->assertDatabaseCount('registration_sms_recipients', 1);
    $this->assertDatabaseCount('verification_codes', 2);
    expect(VerificationCode::findOrFail($id)->consumed_at)->not->toBeNull();
    expect(VerificationCode::findOrFail($replacement)->mobile_number)->toBe('+9779812345678');
    Queue::assertPushed(SendRegistrationSmsJob::class, 2);
    Queue::assertPushed(SendRegistrationSmsJob::class, fn ($job) => $job->verificationId === $id && $job->afterCommit);
    Queue::assertPushed(SendRegistrationSmsJob::class, fn ($job) => $job->verificationId === $replacement && $job->afterCommit);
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

it('queues a new verification when the same resend is submitted again', function (): void {
    Queue::fake();
    $id = $this->postJson('/api/v1/auth/register', ['mobile_number' => '+9779812345678'])
        ->assertCreated()->json('data.verification_id');

    $payload = ['verification_id' => $id];
    $replacement = $this->postJson('/api/v1/auth/verification/resend', $payload)
        ->assertOk()->json('data.verification_id');

    $secondReplacement = $this->postJson('/api/v1/auth/verification/resend', $payload)
        ->assertOk()->json('data.verification_id');

    expect($secondReplacement)->not->toBe($replacement);
    $this->assertDatabaseCount('verification_codes', 3);
    Queue::assertPushed(SendRegistrationSmsJob::class, 3);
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
