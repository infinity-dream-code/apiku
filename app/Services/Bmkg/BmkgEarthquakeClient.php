<?php

namespace App\Services\Bmkg;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BmkgEarthquakeClient
{
    /**
     * Fetch and decode a BMKG/InaTEWS JSON feed.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException when the feed is unavailable or invalid
     */
    public function fetch(string $feedKey): array
    {
        return $this->fetchWithMeta($feedKey)['payload'];
    }

    /**
     * @return array{
     *   payload: array<string, mixed>,
     *   http_status: int,
     *   latency_ms: int,
     *   url: string
     * }
     *
     * @throws RuntimeException
     */
    public function fetchWithMeta(string $feedKey): array
    {
        $url = config("bmkg.sources.{$feedKey}.url")
            ?? config("bmkg.feeds.{$feedKey}");

        if (! is_string($url) || $url === '') {
            throw new RuntimeException("Feed BMKG tidak dikonfigurasi: {$feedKey}");
        }

        $timeout = (int) config('bmkg.http_timeout', 10);
        $retries = (int) config('bmkg.http_retry', 2);
        $started = microtime(true);

        try {
            $response = Http::acceptJson()
                ->timeout($timeout)
                ->retry($retries, 500, throw: false)
                ->get($url);
        } catch (ConnectionException $e) {
            $latency = (int) round((microtime(true) - $started) * 1000);

            Log::channel('bmkg')->warning('Koneksi sumber gempa gagal', [
                'feed' => $feedKey,
                'url' => $url,
                'error' => $e->getMessage(),
                'latency_ms' => $latency,
            ]);

            throw new SourceFetchException(
                "Gagal terhubung ke sumber {$feedKey}: ".$e->getMessage(),
                null,
                $latency,
                0,
                $e
            );
        }

        $latency = (int) round((microtime(true) - $started) * 1000);

        if (! $response->successful()) {
            Log::channel('bmkg')->warning('Respons sumber gempa tidak sukses', [
                'feed' => $feedKey,
                'status' => $response->status(),
                'latency_ms' => $latency,
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new SourceFetchException(
                "Sumber {$feedKey} mengembalikan status HTTP {$response->status()}",
                $response->status(),
                $latency
            );
        }

        $json = $response->json();

        if (! is_array($json) || $json === []) {
            Log::channel('bmkg')->warning('Respons sumber gempa bukan JSON valid', [
                'feed' => $feedKey,
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new RuntimeException("Respons tidak valid untuk sumber {$feedKey}");
        }

        return [
            'payload' => $json,
            'http_status' => $response->status(),
            'latency_ms' => $latency,
            'url' => $url,
        ];
    }
}
