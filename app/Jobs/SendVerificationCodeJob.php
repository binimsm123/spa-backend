<?php

namespace App\Jobs;

use App\Services\SparrowSmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;

class SendVerificationCodeJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly string $mobile,
        public readonly string $message,
    ) {}

    public function handle(SparrowSmsService $sms): void
    {
        $result = $sms->send($this->mobile, $this->message);
        if ($result['status'] !== 'accepted') {
            Log::warning('Verification SMS was not confirmed by Sparrow.', $result);
        }
    }
}
