<?php

namespace App\Services\Bmkg;

use App\Models\EarthquakeEvent;
use App\Services\Bmkg\Dto\NormalizedEarthquake;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EarthquakeIngestService
{
    /**
     * Upsert by fingerprint. Same event updates in place; never create duplicates.
     *
     * @return array{event: EarthquakeEvent, was_created: bool, was_materially_updated: bool}
     */
    public function ingest(NormalizedEarthquake $normalized): array
    {
        return DB::transaction(function () use ($normalized) {
            /** @var EarthquakeEvent|null $existing */
            $existing = EarthquakeEvent::query()
                ->where('fingerprint', $normalized->fingerprint)
                ->lockForUpdate()
                ->first();

            if ($existing === null) {
                $event = EarthquakeEvent::create([
                    ...$normalized->toAttributes(),
                    'first_seen_at' => now(),
                    'last_updated_at' => now(),
                ]);

                Log::channel('bmkg')->info('Kejadian gempa baru disimpan', [
                    'id' => $event->id,
                    'fingerprint' => $event->fingerprint,
                    'magnitude' => $event->magnitude,
                    'region' => $event->region,
                ]);

                return [
                    'event' => $event,
                    'was_created' => true,
                    'was_updated' => false,
                    'was_materially_updated' => false,
                ];
            }

            $materiallyUpdated = $this->hasMaterialChanges($existing, $normalized);

            $existing->fill([
                'potency' => $normalized->potency ?? $existing->potency,
                'felt' => $normalized->felt ?? $existing->felt,
                'shakemap_file' => $normalized->shakemapFile ?? $existing->shakemap_file,
                'shakemap_url' => $normalized->shakemapUrl ?? $existing->shakemap_url,
                'region' => $normalized->region !== '' ? $normalized->region : $existing->region,
                'source_feed' => $this->preferRicherFeed($existing->source_feed, $normalized->sourceFeed),
            ]);

            $payloadChanged = $existing->raw_payload != $normalized->rawPayload;
            $wasUpdated = $existing->isDirty() || $payloadChanged;

            if ($wasUpdated) {
                $existing->raw_payload = $normalized->rawPayload;
                $existing->last_updated_at = now();
                $existing->save();

                Log::channel('bmkg')->info('Kejadian gempa diperbarui', [
                    'id' => $existing->id,
                    'fingerprint' => $existing->fingerprint,
                    'material' => $materiallyUpdated,
                    'changes' => array_keys($existing->getChanges()),
                ]);
            }

            return [
                'event' => $existing->refresh(),
                'was_created' => false,
                'was_updated' => $wasUpdated,
                'was_materially_updated' => $materiallyUpdated,
            ];
        });
    }

    /**
     * @param  array<int, NormalizedEarthquake>  $events
     * @return array{created: int, updated: int, unchanged: int, notify_ids: array<int, int>}
     */
    public function ingestMany(array $events): array
    {
        $created = 0;
        $updated = 0;
        $unchanged = 0;
        $notifyIds = [];

        foreach ($events as $event) {
            $result = $this->ingest($event);

            if ($result['was_created']) {
                $created++;
                $notifyIds[] = $result['event']->id;
            } elseif ($result['was_updated']) {
                $updated++;
                // Pembaruan pada kejadian yang sama tidak membuat event baru / notifikasi duplikat.
            } else {
                $unchanged++;
            }
        }

        return [
            'created' => $created,
            'updated' => $updated,
            'unchanged' => $unchanged,
            'notify_ids' => array_values(array_unique($notifyIds)),
        ];
    }

    private function hasMaterialChanges(EarthquakeEvent $existing, NormalizedEarthquake $normalized): bool
    {
        return ($normalized->felt !== null && $normalized->felt !== $existing->felt)
            || ($normalized->potency !== null && $normalized->potency !== $existing->potency)
            || ($normalized->shakemapFile !== null && $normalized->shakemapFile !== $existing->shakemap_file);
    }

    private function preferRicherFeed(string $current, string $incoming): string
    {
        $priority = [
            'gempaql' => 1,
            'lastql' => 2,
            'gempaterkini' => 3,
            'autogempa' => 4,
            'gempadirasakan' => 5,
            'datagempa' => 6,
        ];

        $currentRank = $priority[$current] ?? 0;
        $incomingRank = $priority[$incoming] ?? 0;

        return $incomingRank >= $currentRank ? $incoming : $current;
    }
}
