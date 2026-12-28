<?php

namespace App\Services\Notification;

use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FonnteService
{
    /**
     * Kirim teks dulu. Lokasi dikirim terpisah agar tidak menimpa pesan teks.
     * (Fonnte: jika message+location digabung, sering hanya pin lokasi yang masuk.)
     *
     * @return array{success: bool, response: ?array, error: ?string}
     */
    public function sendMessage(string $targetPhone, string $message, ?string $location = null): array
    {
        $textResult = $this->request($targetPhone, [
            'message' => $message,
            'preview' => 'false',
        ]);

        if (! $textResult['success']) {
            return $textResult;
        }

        $responses = ['text' => $textResult['response']];

        if ($location !== null && $location !== '') {
            // Best-effort: gagal kirim pin tidak menggagalkan teks yang sudah terkirim.
            $locationResult = $this->request($targetPhone, [
                'message' => 'Lokasi terakhir dari aplikasi SELAMET',
                'location' => $location,
                'preview' => 'false',
            ]);

            $responses['location'] = $locationResult['response'] ?? ['error' => $locationResult['error']];

            if (! $locationResult['success']) {
                Log::channel('fonnte')->warning('Teks terkirim, tetapi pin lokasi gagal', [
                    'target' => $targetPhone,
                    'error' => $locationResult['error'],
                ]);
            }
        }

        return [
            'success' => true,
            'response' => $responses,
            'error' => null,
        ];
    }

    /**
     * @param  array<string, string>  $fields
     * @return array{success: bool, response: ?array, error: ?string}
     */
    private function request(string $targetPhone, array $fields): array
    {
        $targetPhone = PhoneNumber::forFonnte($targetPhone) ?? $targetPhone;
        $token = config('fonnte.token');

        if (! is_string($token) || $token === '') {
            Log::channel('fonnte')->warning('FONNTE_TOKEN kosong; pesan tidak dikirim');

            return [
                'success' => false,
                'response' => null,
                'error' => 'FONNTE_TOKEN_MISSING',
            ];
        }

        $payload = array_merge([
            'target' => $targetPhone,
            'countryCode' => (string) config('fonnte.country_code', '62'),
        ], $fields);

        $response = Http::withHeaders([
            'Authorization' => $token,
        ])
            ->asForm()
            ->timeout((int) config('fonnte.http_timeout', 15))
            ->post(rtrim((string) config('fonnte.base_url'), '/').'/send', $payload);

        $json = $response->json();

        if ($response->successful() && data_get($json, 'status') !== false) {
            Log::channel('fonnte')->info('Request Fonnte sukses', [
                'target' => $targetPhone,
                'has_location' => array_key_exists('location', $fields),
                'response' => $json,
            ]);

            return [
                'success' => true,
                'response' => is_array($json) ? $json : null,
                'error' => null,
            ];
        }

        Log::channel('fonnte')->warning('Request Fonnte gagal', [
            'target' => $targetPhone,
            'status' => $response->status(),
            'body' => mb_substr($response->body(), 0, 500),
        ]);

        return [
            'success' => false,
            'response' => is_array($json) ? $json : null,
            'error' => is_array($json)
                ? (string) (data_get($json, 'reason') ?? data_get($json, 'message') ?? 'FONNTE_SEND_FAILED')
                : 'FONNTE_SEND_FAILED',
        ];
    }
}
