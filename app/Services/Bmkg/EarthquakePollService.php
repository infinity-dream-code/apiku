<?php

namespace App\Services\Bmkg;

use Illuminate\Support\Facades\Log;
use RuntimeException;

class EarthquakePollService
{
    public function __construct(
        private readonly BmkgEarthquakeClient $client,
        private readonly BmkgEarthquakeNormalizer $normalizer,
        private readonly EarthquakeIngestService $ingestService,
    ) {
    }

    /**
     * Poll configured BMKG feeds and ingest validated events.
     *
     * @param  array<int, string>|null  $feeds
     * @return array{
     *   feeds_ok: array<int, string>,
     *   feeds_failed: array<string, string>,
     *   created: int,
     *   updated: int,
     *   unchanged: int,
     *   notify_ids: array<int, int>
     * }
     */
    public function poll(?array $feeds = null): array
    {
        $feeds ??= array_keys(config('bmkg.feeds', []));

        $feedsOk = [];
        $feedsFailed = [];
        $allNormalized = [];

        foreach ($feeds as $feed) {
            try {
                $payload = $this->client->fetch($feed);
                $normalized = $this->normalizer->normalize($payload, $feed);
                $allNormalized = array_merge($allNormalized, $normalized);
                $feedsOk[] = $feed;

                Log::channel('bmkg')->info('Feed BMKG diproses', [
                    'feed' => $feed,
                    'normalized_count' => count($normalized),
                ]);
            } catch (RuntimeException $e) {
                $feedsFailed[$feed] = $e->getMessage();

                Log::channel('bmkg')->error('Gagal memproses feed BMKG', [
                    'feed' => $feed,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Deduplicate in-memory by fingerprint (same event can appear in multiple feeds).
        $unique = [];
        foreach ($allNormalized as $event) {
            $existing = $unique[$event->fingerprint] ?? null;
            if ($existing === null) {
                $unique[$event->fingerprint] = $event;
                continue;
            }

            // Prefer richer payload (felt/shakemap/potency).
            $unique[$event->fingerprint] = $this->preferRicher($existing, $event);
        }

        $stats = $this->ingestService->ingestMany(array_values($unique));

        return [
            'feeds_ok' => $feedsOk,
            'feeds_failed' => $feedsFailed,
            'created' => $stats['created'],
            'updated' => $stats['updated'],
            'unchanged' => $stats['unchanged'],
            'notify_ids' => $stats['notify_ids'],
        ];
    }

    private function preferRicher(
        \App\Services\Bmkg\Dto\NormalizedEarthquake $a,
        \App\Services\Bmkg\Dto\NormalizedEarthquake $b
    ): \App\Services\Bmkg\Dto\NormalizedEarthquake {
        $score = static function ($e): int {
            return ($e->felt ? 4 : 0)
                + ($e->shakemapFile ? 2 : 0)
                + ($e->potency ? 1 : 0);
        };

        return $score($b) >= $score($a) ? $b : $a;
    }
}
