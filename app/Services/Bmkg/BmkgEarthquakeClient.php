<?php

namespace App\Services\Bmkg;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BmkgEarthquakeClient
{
    /**
     * Fetch and decode a BMKG JSON feed.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException when the feed is unavailable or invalid
     */
    public function fetch(string $feedKey): array
    {
        $url = config("bmkg.feeds.{$feedKey}");

        if (! is_string($url) || $url === '') {
            throw new RuntimeException("Feed BMKG tidak dikonfigurasi: {$feedKey}");
        }

        $timeout = (int) config('bmkg.http_timeout', 10);
        $retries = (int) config('bmkg.http_retry', 2);

        try {
            $response = Http::acceptJson()
                ->timeout($timeout)
                ->retry($retries, 500, throw: false)
                ->get($url);
        } catch (ConnectionException $e) {
            Log::channel('bmkg')->warning('Koneksi BMKG gagal', [
                'feed' => $feedKey,
                'url' => $url,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException("Gagal terhubung ke BMKG ({$feedKey}): ".$e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            Log::channel('bmkg')->warning('Respons BMKG tidak sukses', [
                'feed' => $feedKey,
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new RuntimeException("BMKG mengembalikan status HTTP {$response->status()} untuk feed {$feedKey}");
        }

        $json = $response->json();

        if (! is_array($json) || $json === []) {
            Log::channel('bmkg')->warning('Respons BMKG bukan JSON valid', [
                'feed' => $feedKey,
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new RuntimeException("Respons BMKG tidak valid untuk feed {$feedKey}");
        }

        return $json;
    }
}
