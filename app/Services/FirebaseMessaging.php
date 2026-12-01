<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use SensitiveParameter;

class FirebaseMessaging
{
    public function send(Notification $notification, #[SensitiveParameter] string $token): Response
    {
        $project = (string) config('services.fcm.project_id');

        return Http::acceptJson()->withToken($this->accessToken())
            ->connectTimeout(5)->timeout(10)
            ->post('https://fcm.googleapis.com/v1/projects/'.rawurlencode($project).'/messages:send', [
                'message' => [
                    'token' => $token,
                    'notification' => array_filter([
                        'title' => $notification->title,
                        'body' => $notification->body,
                    ], fn ($value) => $value !== null),
                    'data' => [
                        'notification_id' => (string) $notification->getKey(),
                        'type' => (string) $notification->type,
                    ],
                ],
            ]);
    }

    private function accessToken(): string
    {
        $path = (string) config('services.fcm.credentials');
        $cacheKey = 'fcm:access-token:'.hash('sha256', $path.'|'.config('services.fcm.project_id'));
        $cached = Cache::get($cacheKey);
        if (is_string($cached)) {
            return Crypt::decryptString($cached);
        }

        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The FCM service account file is unreadable.');
        }
        $credentials = json_decode(file_get_contents($path), true);
        if (($credentials['type'] ?? null) !== 'service_account'
            || ! is_string($credentials['client_email'] ?? null)
            || ! is_string($credentials['private_key'] ?? null)) {
            throw new RuntimeException('The FCM service account file is invalid.');
        }

        $endpoint = 'https://oauth2.googleapis.com/token';
        $issuedAt = time();
        $claims = $this->base64Url(json_encode([
            'iss' => $credentials['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => $endpoint,
            'iat' => $issuedAt,
            'exp' => $issuedAt + 3600,
        ], JSON_THROW_ON_ERROR));
        $jwt = $this->base64Url('{"alg":"RS256","typ":"JWT"}').'.'.$claims;
        if (! openssl_sign($jwt, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the FCM service account assertion.');
        }

        $response = Http::asForm()->acceptJson()->connectTimeout(5)->timeout(10)->post($endpoint, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt.'.'.$this->base64Url($signature),
        ]);
        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException("FCM OAuth token exchange failed (HTTP {$response->status()}).");
        }

        Cache::put($cacheKey, Crypt::encryptString($token), max(1, (int) $response->json('expires_in', 3600) - 60));

        return $token;
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
