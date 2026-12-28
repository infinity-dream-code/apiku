<?php

namespace App\Services\Notification;

use App\Models\DeviceToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class FcmService
{
    /**
     * @param  array<string, string>  $data
     * @return array{success: bool, message_id: ?string, error: ?string, invalid_token: bool}
     */
    public function sendToToken(
        string $token,
        string $title,
        string $body,
        array $data = [],
        ?string $androidChannelId = null,
    ): array {
        if (! config('fcm.enabled')) {
            Log::channel('fcm')->info('FCM dinonaktifkan; notifikasi tidak dikirim', [
                'title' => $title,
            ]);

            return [
                'success' => false,
                'message_id' => null,
                'error' => 'FCM_DISABLED',
                'invalid_token' => false,
            ];
        }

        $projectId = config('fcm.project_id');
        if (! is_string($projectId) || $projectId === '') {
            return [
                'success' => false,
                'message_id' => null,
                'error' => 'FCM_PROJECT_ID_MISSING',
                'invalid_token' => false,
            ];
        }

        try {
            $accessToken = $this->accessToken();
        } catch (RuntimeException $e) {
            Log::channel('fcm')->error('Gagal mendapatkan access token FCM', [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message_id' => null,
                'error' => $e->getMessage(),
                'invalid_token' => false,
            ];
        }

        $stringData = [];
        foreach ($data as $key => $value) {
            $stringData[(string) $key] = (string) $value;
        }

        // channel_id wajib di Android 8+ agar masuk channel app (bukan "Miscellaneous").
        $channelId = $androidChannelId
            ?: (string) ($stringData['android_channel_id'] ?? 'selamet_default_v1');

        $androidNotification = [
            'channel_id' => $channelId,
            'sound' => 'default',
            'default_vibrate_timings' => true,
            'notification_priority' => 'PRIORITY_HIGH',
            'tag' => str_starts_with($channelId, 'selamet_check_in')
                ? 'check_in_daily'
                : null,
        ];

        $androidNotification = array_filter(
            $androidNotification,
            static fn ($value) => $value !== null
        );

        $response = Http::withToken($accessToken)
            ->timeout((int) config('fcm.http_timeout', 15))
            ->acceptJson()
            ->post("https://fcm.googleapis.com/v1/projects/{$projectId}/messages:send", [
                'message' => [
                    'token' => $token,
                    'notification' => [
                        'title' => $title,
                        'body' => $body,
                    ],
                    'data' => $stringData,
                    'android' => [
                        'priority' => 'high',
                        'ttl' => '86400s',
                        'notification' => $androidNotification,
                    ],
                ],
            ]);

        if ($response->successful()) {
            return [
                'success' => true,
                'message_id' => $response->json('name'),
                'error' => null,
                'invalid_token' => false,
            ];
        }

        $errorCode = (string) data_get($response->json(), 'error.details.0.errorCode', data_get($response->json(), 'error.status', 'UNKNOWN'));
        $invalid = in_array($errorCode, ['UNREGISTERED', 'INVALID_ARGUMENT', 'NOT_FOUND'], true)
            || str_contains(strtoupper($response->body()), 'UNREGISTERED');

        Log::channel('fcm')->warning('Pengiriman FCM gagal', [
            'status' => $response->status(),
            'error_code' => $errorCode,
            'body' => mb_substr($response->body(), 0, 500),
        ]);

        return [
            'success' => false,
            'message_id' => null,
            'error' => $errorCode,
            'invalid_token' => $invalid,
        ];
    }

    public function invalidateToken(DeviceToken $deviceToken): void
    {
        $deviceToken->markInvalid();

        Log::channel('fcm')->info('Device token dinonaktifkan', [
            'device_token_id' => $deviceToken->id,
            'user_id' => $deviceToken->user_id,
        ]);
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm_access_token', 3000, function () {
            $credentials = $this->credentials();

            $now = time();
            $header = $this->base64UrlEncode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claim = $this->base64UrlEncode(json_encode([
                'iss' => $credentials['client_email'],
                'scope' => config('fcm.scope'),
                'aud' => config('fcm.token_uri'),
                'iat' => $now,
                'exp' => $now + 3600,
            ]));

            $unsigned = $header.'.'.$claim;
            $privateKey = openssl_pkey_get_private($credentials['private_key']);

            if ($privateKey === false) {
                throw new RuntimeException('FCM private key tidak valid.');
            }

            $signature = '';
            $signed = openssl_sign($unsigned, $signature, $privateKey, OPENSSL_ALGO_SHA256);

            if (! $signed) {
                throw new RuntimeException('Gagal menandatangani JWT FCM.');
            }

            $jwt = $unsigned.'.'.$this->base64UrlEncode($signature);

            $response = Http::asForm()
                ->timeout((int) config('fcm.http_timeout', 15))
                ->post(config('fcm.token_uri'), [
                    'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                    'assertion' => $jwt,
                ]);

            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException('Gagal mengambil OAuth token Google untuk FCM.');
            }

            return (string) $response->json('access_token');
        });
    }

    /**
     * @return array{client_email: string, private_key: string}
     */
    private function credentials(): array
    {
        $path = config('fcm.credentials_path');

        if (! is_string($path) || $path === '') {
            throw new RuntimeException('FCM_CREDENTIALS_PATH belum dikonfigurasi.');
        }

        $candidates = [$path, base_path($path), storage_path($path)];
        $fullPath = null;

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                $fullPath = $candidate;
                break;
            }
        }

        if ($fullPath === null) {
            throw new RuntimeException("File kredensial FCM tidak ditemukan: {$path}");
        }

        $json = json_decode((string) file_get_contents($fullPath), true);

        if (! is_array($json) || empty($json['client_email']) || empty($json['private_key'])) {
            throw new RuntimeException('Format kredensial FCM tidak valid.');
        }

        return [
            'client_email' => (string) $json['client_email'],
            'private_key' => (string) $json['private_key'],
        ];
    }

    private function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
