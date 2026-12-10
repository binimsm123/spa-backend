<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class SparrowSmsService
{
    /** @return array{status: 'accepted'|'rejected'|'unknown', code: ?int, reason: ?string} */
    public function send(string $mobile, string $message): array
    {
        $recipient = preg_replace('/^\+977/', '', trim($mobile));

        if (! preg_match('/^9[0-9]{9}$/D', $recipient)) {
            return ['status' => 'rejected', 'code' => null, 'reason' => 'invalid_recipient'];
        }

        try {
            $response = Http::asForm()
                ->withoutRedirecting()
                ->timeout((int) config('services.sparrow.timeout', 10))
                ->post(config('services.sparrow.endpoint'), [
                    'token' => config('services.sparrow.token'),
                    'from' => config('services.sparrow.sender'),
                    'to' => $recipient,
                    'text' => $message,
                ]);
        } catch (ConnectionException) {
            return ['status' => 'unknown', 'code' => null, 'reason' => 'connection_failed'];
        }

        $code = filter_var($response->json('response_code'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 100, 'max_range' => 9999],
        ]) ?: null;

        if ($response->successful() && $code === 200) {
            return ['status' => 'accepted', 'code' => $code, 'reason' => null];
        }

        $reason = match ($code) {
            1000 => 'missing_required_field',
            1001 => 'ip_address_not_allowed',
            1002 => 'invalid_token',
            1003, 1004 => 'inactive_account',
            1005, 1006 => 'expired_account',
            1007, 1011 => 'invalid_recipient',
            1008 => 'invalid_sender',
            1010 => 'empty_message',
            1012 => 'no_credits',
            1013 => 'insufficient_credits',
            default => null,
        };

        if ($reason !== null && ($response->clientError() || $response->successful())) {
            return ['status' => 'rejected', 'code' => $code, 'reason' => $reason];
        }

        return ['status' => 'unknown', 'code' => $code, 'reason' => 'unexpected_response'];
    }
}
