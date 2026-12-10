<?php

namespace App\Jobs;

use App\Enums\VerificationType;
use App\Models\VerificationCode;
use App\Services\AuthService;
use App\Services\SparrowSmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendRegistrationSmsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $verificationId) {}

    public function handle(SparrowSmsService $sms): void
    {
        $verification = VerificationCode::query()->find($this->verificationId);
        if ($verification === null || $verification->type !== VerificationType::Registration) {
            return;
        }

        // Claim before contacting Sparrow. If the worker dies, acceptance is unknown.
        $claimed = VerificationCode::query()->whereKey($this->verificationId)
            ->where('sms_status', 'queued')
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now())
            ->update(['sms_status' => 'unknown']);

        if ($claimed !== 1) {
            return;
        }

        $result = $sms->send(
            $verification->mobile_number,
            AuthService::verificationMessage($verification->code, VerificationType::Registration),
        );

        $verification->forceFill([
            'sms_status' => $result['status'],
            'sms_provider_code' => $result['code'],
        ])->save();

        if ($result['status'] !== 'accepted') {
            Log::warning('Registration SMS was not confirmed by Sparrow.', [
                'verification_id' => $this->verificationId,
                ...$result,
            ]);
        }
    }
}
