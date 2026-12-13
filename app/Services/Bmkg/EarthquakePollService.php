<?php

namespace App\Services\Bmkg;

use App\Models\EarthquakeEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

class EarthquakePollService
{
    public function __construct(
        private readonly BmkgEarthquakeClient $client,
        private readonly SourceNormalizer $sourceNormalizer,
        private readonly EventReconciliationService $reconciliation,
        private readonly EarthquakeSourceHealthService $healthService,
        private readonly AlertDecisionEngine $alertDecision,
    ) {
    }

    /**
     * Poll configured multi-source feeds independently and reconcile events.
     *
     * @param  array<int, string>|null  $feeds
     * @return array{
     *   feeds_ok: array<int, string>,
     *   feeds_failed: array<string, string>,
     *   feeds_skipped: array<int, string>,
     *   created: int,
     *   updated: int,
     *   unchanged: int,
     *   duplicates: int,
     *   unmatched: int,
     *   notify_ids: array<int, int>,
     *   using_stale_cache: bool,
     *   disclaimer: string
     * }
     */
    public function poll(?array $feeds = null, bool $force = false): array
    {
        $explicitFeeds = $feeds !== null;
        $feeds ??= array_keys(config('bmkg.sources', []));

        $feedsOk = [];
        $feedsFailed = [];
        $feedsSkipped = [];
        $created = 0;
        $updated = 0;
        $unchanged = 0;
        $duplicates = 0;
        $unmatched = 0;
        $notifyIds = [];
        $touchedEventIds = [];

        foreach ($feeds as $feed) {
            $source = config("bmkg.sources.{$feed}");

            if (! is_array($source) || ! ($source['enabled'] ?? true)) {
                $feedsSkipped[] = $feed;
                continue;
            }

            if (! $this->healthService->shouldPoll($feed, $force || $explicitFeeds)) {
                $feedsSkipped[] = $feed;
                Log::channel('bmkg')->debug('Lewati poll (interval belum lewat)', [
                    'feed' => $feed,
                ]);
                continue;
            }

            try {
                $meta = $this->client->fetchWithMeta($feed);
                $normalized = $this->sourceNormalizer->normalize($feed, $meta['payload']);

                $feedDuplicates = 0;
                $feedUnmatched = 0;
                $feedCreated = 0;
                $feedUpdated = 0;

                foreach ($normalized as $observation) {
                    $result = $this->reconciliation->ingest($observation);

                    if ($result['was_duplicate']) {
                        $feedDuplicates++;
                        $duplicates++;
                    }

                    if ($result['was_created']) {
                        $feedCreated++;
                        $created++;
                    } elseif ($result['was_updated'] || $result['parameters_changed']) {
                        $feedUpdated++;
                        $updated++;
                    } else {
                        $unchanged++;
                    }

                    if ($result['was_unmatched']) {
                        $feedUnmatched++;
                        $unmatched++;
                    }

                    if ($result['event'] !== null) {
                        $eventId = (int) $result['event']->id;
                        $touchedEventIds[$eventId] = [
                            'was_created' => ($touchedEventIds[$eventId]['was_created'] ?? false) || $result['was_created'],
                            'parameters_changed' => ($touchedEventIds[$eventId]['parameters_changed'] ?? false) || $result['parameters_changed'],
                        ];
                    }
                }

                // Coba cocokkan ulang kandidat unmatched setelah data baru.
                $this->reconciliation->retryUnmatched(50);

                $this->healthService->markSuccess($feed, [
                    'http_status' => $meta['http_status'],
                    'latency_ms' => $meta['latency_ms'],
                    'event_count' => count($normalized),
                    'duplicates' => $feedDuplicates,
                    'unmatched' => $feedUnmatched,
                ]);

                $feedsOk[] = $feed;

                Log::channel('bmkg')->info('Sumber gempa diproses', [
                    'feed' => $feed,
                    'normalized_count' => count($normalized),
                    'created' => $feedCreated,
                    'updated' => $feedUpdated,
                    'duplicates' => $feedDuplicates,
                    'unmatched' => $feedUnmatched,
                ]);
            } catch (Throwable $e) {
                $httpStatus = $e instanceof SourceFetchException ? $e->httpStatus : null;
                $latencyMs = $e instanceof SourceFetchException ? $e->latencyMs : null;

                $this->healthService->markFailure(
                    $feed,
                    $e->getMessage(),
                    $httpStatus,
                    $latencyMs
                );

                $feedsFailed[$feed] = $e->getMessage();

                Log::channel('bmkg')->error('Gagal memproses sumber gempa', [
                    'feed' => $feed,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        foreach ($touchedEventIds as $eventId => $flags) {
            $event = EarthquakeEvent::query()->find($eventId);
            if ($event === null) {
                continue;
            }

            $decision = $this->alertDecision->decide(
                $event,
                (bool) $flags['was_created'],
                (bool) $flags['parameters_changed']
            );

            if ($decision['should_notify']) {
                $notifyIds[] = $eventId;
                $this->alertDecision->markNotified($event);
            } else {
                Log::channel('bmkg')->info('AlertDecision: skip notify', [
                    'event_id' => $eventId,
                    'reason' => $decision['reason'],
                ]);
            }
        }

        $usingStaleCache = $feedsOk === [] && $feedsFailed !== [];

        if ($usingStaleCache) {
            // Jangan anggap tidak ada data = tidak ada gempa. Tandai data tersimpan sebagai stale.
            EarthquakeEvent::query()
                ->where('is_stale', false)
                ->where('last_updated_at', '<', now()->subMinutes(30))
                ->limit(200)
                ->update(['is_stale' => true]);

            Log::channel('bmkg')->warning('Semua sumber gagal; memakai data tersimpan (stale)', [
                'failed' => array_keys($feedsFailed),
                'disclaimer' => config('bmkg.disclaimer'),
            ]);
        }

        return [
            'feeds_ok' => $feedsOk,
            'feeds_failed' => $feedsFailed,
            'feeds_skipped' => $feedsSkipped,
            'created' => $created,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'duplicates' => $duplicates,
            'unmatched' => $unmatched,
            'notify_ids' => array_values(array_unique($notifyIds)),
            'using_stale_cache' => $usingStaleCache,
            'disclaimer' => (string) config('bmkg.disclaimer'),
        ];
    }
}
