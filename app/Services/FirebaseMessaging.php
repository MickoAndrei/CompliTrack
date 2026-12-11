<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class FirebaseMessaging
{
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private ?string $accessToken = null;
    private int $expiresAt = 0;

    public static function enabled(): bool
    {
        return (bool) (config('services.fcm.project_id') && config('services.fcm.credentials'));
    }

    public function send(string $fid, string $notificationId): bool
    {
        $project = rawurlencode(config('services.fcm.project_id'));
        $response = Http::withToken($this->accessToken())->timeout(10)->post(
            "https://fcm.googleapis.com/v1/projects/{$project}/messages:send",
            ['message' => [
                'fid' => $fid,
                'notification' => [
                    'title' => 'CompliTrack',
                    'body' => 'You have a new notification.',
                ],
                'data' => ['notificationId' => $notificationId],
                'android' => ['ttl' => '300s'],
            ]],
        );

        foreach ($response->json('error.details') ?? [] as $detail) {
            if (($detail['errorCode'] ?? null) === 'UNREGISTERED') {
                return false;
            }
        }

        if ($response->failed()) {
            throw new RuntimeException('FCM send failed with HTTP '.$response->status().'.');
        }

        return true;
    }

    private function accessToken(): string
    {
        if ($this->accessToken !== null && $this->expiresAt > time() + 60) {
            return $this->accessToken;
        }

        $path = config('services.fcm.credentials');
        if (! is_readable($path)) {
            throw new RuntimeException('The FCM service account file is unreadable.');
        }

        $account = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
        if (empty($account['client_email']) || empty($account['private_key'])) {
            throw new RuntimeException('The FCM service account file is incomplete.');
        }

        $now = time();
        $claims = [
            'iss' => $account['client_email'],
            'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
            'aud' => self::TOKEN_URL,
            'iat' => $now,
            'exp' => $now + 3600,
        ];
        $assertion = $this->encode('{"alg":"RS256","typ":"JWT"}').'.'
            .$this->encode(json_encode($claims, JSON_THROW_ON_ERROR));

        if (! openssl_sign($assertion, $signature, $account['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the FCM service account assertion.');
        }

        $response = Http::asForm()->timeout(10)->post(self::TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $assertion.'.'.$this->encode($signature),
        ]);
        $token = $response->json('access_token');
        if ($response->failed() || ! is_string($token) || $token === '') {
            throw new RuntimeException('FCM authorization failed with HTTP '.$response->status().'.');
        }

        $this->expiresAt = $now + (int) $response->json('expires_in');
        return $this->accessToken = $token;
    }

    private function encode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
