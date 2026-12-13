<?php

namespace App\Services\Bmkg;

use App\Models\EarthquakeEvent;
use App\Models\EarthquakeObservation;
use App\Services\Bmkg\Dto\NormalizedObservation;
use App\Services\Location\Haversine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class EventReconciliationService
{
    /**
     * Upsert observation and reconcile to a canonical earthquake event.
     *
     * @return array{
     *   observation: EarthquakeObservation,
     *   event: ?EarthquakeEvent,
     *   was_created: bool,
     *   was_duplicate: bool,
     *   was_updated: bool,
     *   was_unmatched: bool,
     *   parameters_changed: bool
     * }
     */
    public function ingest(NormalizedObservation $normalized): array
    {
        return DB::transaction(function () use ($normalized) {
            $existing = EarthquakeObservation::query()
                ->where('source_key', $normalized->sourceKey)
                ->where('observation_fingerprint', $normalized->observationFingerprint)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                $existing->fill([
                    ...$normalized->toObservationAttributes(),
                    'fetched_at' => now(),
                ]);

                // fetched_at selalu berubah; anggap update hanya jika field data berubah.
                $dataChanged = $existing->isDirty(array_keys($normalized->toObservationAttributes()));
                if ($existing->isDirty()) {
                    $existing->save();
                }

                $event = null;
                $parametersChanged = false;
                $eventUpdated = false;

                if ($existing->earthquake_event_id) {
                    $event = EarthquakeEvent::query()
                        ->lockForUpdate()
                        ->find($existing->earthquake_event_id);

                    if ($event !== null) {
                        [$parametersChanged, $eventUpdated] = $this->refreshEventFromObservations($event);
                    }
                } elseif ($existing->match_status === 'unmatched') {
                    [$event, $wasCreated, $parametersChanged, $eventUpdated] = $this->reconcileObservation($existing);
                }

                return [
                    'observation' => $existing->refresh(),
                    'event' => $event,
                    'was_created' => false,
                    'was_duplicate' => true,
                    'was_updated' => $dataChanged || $eventUpdated || $parametersChanged,
                    'was_unmatched' => $existing->match_status === 'unmatched',
                    'parameters_changed' => $parametersChanged,
                ];
            }

            $observation = EarthquakeObservation::create([
                ...$normalized->toObservationAttributes(),
                'fetched_at' => now(),
                'match_status' => 'unmatched',
            ]);

            [$event, $wasCreated, $parametersChanged] = $this->reconcileObservation($observation);

            return [
                'observation' => $observation->refresh(),
                'event' => $event,
                'was_created' => $wasCreated,
                'was_duplicate' => false,
                'was_updated' => false,
                'was_unmatched' => $observation->match_status === 'unmatched',
                'parameters_changed' => $parametersChanged,
            ];
        });
    }

    /**
     * Retry matching for unmatched observations when new data arrives.
     */
    public function retryUnmatched(?int $limit = 100): int
    {
        $query = EarthquakeObservation::query()
            ->where('match_status', 'unmatched')
            ->orderByDesc('occurred_at')
            ->limit($limit ?? 100);

        $matched = 0;

        foreach ($query->get() as $observation) {
            DB::transaction(function () use ($observation, &$matched) {
                $locked = EarthquakeObservation::query()
                    ->whereKey($observation->id)
                    ->lockForUpdate()
                    ->first();

                if ($locked === null || $locked->match_status !== 'unmatched') {
                    return;
                }

                [$event] = $this->reconcileObservation($locked, false);

                if ($event !== null) {
                    $matched++;
                }
            });
        }

        return $matched;
    }

    /**
     * @return array{0: ?EarthquakeEvent, 1: bool, 2: bool, 3: bool} [event, wasCreated, parametersChanged, eventUpdated]
     */
    private function reconcileObservation(
        EarthquakeObservation $observation,
        bool $createIfMissing = true
    ): array {
        $match = $this->findMatch($observation);

        if ($match !== null) {
            /** @var EarthquakeEvent $event */
            $event = $match['event'];
            $method = $match['method'];

            // Jangan timpa rekaman sumber lain — hanya tautkan observation.
            $observation->forceFill([
                'earthquake_event_id' => $event->id,
                'match_status' => $method === 'fuzzy_candidate' ? 'candidate' : 'matched',
                'match_method' => $method,
            ])->save();

            [$parametersChanged, $eventUpdated] = $this->refreshEventFromObservations($event);

            Log::channel('bmkg')->info('Observation dicocokkan ke event', [
                'observation_id' => $observation->id,
                'event_id' => $event->id,
                'method' => $method,
                'source' => $observation->source_key,
            ]);

            return [$event->refresh(), false, $parametersChanged, $eventUpdated];
        }

        if (! $createIfMissing) {
            return [null, false, false, false];
        }

        // History-only tanpa ID resmi yang cocok: tetap buat event referensi, status uncertain jika lemah.
        $event = $this->createEventFromObservation($observation);

        $observation->forceFill([
            'earthquake_event_id' => $event->id,
            'match_status' => 'matched',
            'match_method' => 'new_event',
        ])->save();

        $this->refreshEventFromObservations($event);

        return [$event->refresh(), true, false, false];
    }

    /**
     * @return array{event: EarthquakeEvent, method: string}|null
     */
    private function findMatch(EarthquakeObservation $observation): ?array
    {
        if ($observation->source_event_id) {
            $byId = $this->findByOfficialId($observation);
            if ($byId !== null) {
                return ['event' => $byId, 'method' => 'official_id'];
            }
        }

        $fuzzy = $this->findBySpatioTemporal($observation);
        if ($fuzzy !== null) {
            return $fuzzy;
        }

        return null;
    }

    private function findByOfficialId(EarthquakeObservation $observation): ?EarthquakeEvent
    {
        $id = (string) $observation->source_event_id;

        $linkedObservation = EarthquakeObservation::query()
            ->whereNotNull('earthquake_event_id')
            ->where('id', '!=', $observation->id)
            ->where('source_event_id', $id)
            ->orderByDesc('id')
            ->first();

        if ($linkedObservation?->earthquake_event_id) {
            return EarthquakeEvent::query()
                ->lockForUpdate()
                ->find($linkedObservation->earthquake_event_id);
        }

        // Cross-format: datagempa eventid sering muncul di nama shakemap Open Data.
        $byShakemap = EarthquakeObservation::query()
            ->whereNotNull('earthquake_event_id')
            ->where('id', '!=', $observation->id)
            ->where(function ($q) use ($id) {
                $q->where('shakemap_file', 'like', $id.'%')
                    ->orWhere('source_event_id', $id);
            })
            ->orderByDesc('id')
            ->first();

        if ($byShakemap?->earthquake_event_id) {
            return EarthquakeEvent::query()
                ->lockForUpdate()
                ->find($byShakemap->earthquake_event_id);
        }

        $events = EarthquakeEvent::query()
            ->whereNotNull('official_event_ids')
            ->where('bmkg_datetime', '>=', now()->subHours(
                (int) config('bmkg.reconciliation.candidate_lookback_hours', 48)
            ))
            ->lockForUpdate()
            ->get();

        foreach ($events as $event) {
            $ids = $event->official_event_ids ?? [];
            if (in_array($id, $ids, true)) {
                return $event;
            }
        }

        return null;
    }

    /**
     * @return array{event: EarthquakeEvent, method: string}|null
     */
    private function findBySpatioTemporal(EarthquakeObservation $observation): ?array
    {
        $cfg = config('bmkg.reconciliation', []);
        $timeTol = (int) ($cfg['time_tolerance_seconds'] ?? 120);
        $distTol = (float) ($cfg['distance_tolerance_km'] ?? 50);
        $magTol = (float) ($cfg['magnitude_tolerance'] ?? 0.5);
        $depthTol = (float) ($cfg['depth_tolerance_km'] ?? 30);
        $requireMag = (bool) ($cfg['require_magnitude_agreement'] ?? true);

        $occurred = Carbon::parse($observation->occurred_at);

        $candidates = EarthquakeEvent::query()
            ->whereBetween('bmkg_datetime', [
                $occurred->copy()->subSeconds($timeTol),
                $occurred->copy()->addSeconds($timeTol),
            ])
            ->lockForUpdate()
            ->get();

        $best = null;
        $bestScore = PHP_FLOAT_MAX;

        foreach ($candidates as $event) {
            $distance = Haversine::distanceKm(
                (float) $observation->latitude,
                (float) $observation->longitude,
                (float) $event->latitude,
                (float) $event->longitude,
            );

            if ($distance > $distTol) {
                continue;
            }

            $magDelta = abs((float) $observation->magnitude - (float) $event->magnitude);
            $depthDelta = abs((float) $observation->depth_km - (float) $event->depth_km);
            $timeDelta = abs($occurred->diffInSeconds(Carbon::parse($event->bmkg_datetime)));

            // Wajib sepakat magnitudo — jangan gabungkan hanya karena dekat lokasi+waktu.
            if ($requireMag && $magDelta > $magTol) {
                continue;
            }

            // Kedalaman membantu konfirmasi; jika jauh sekali turunkan ke candidate.
            $confident = $magDelta <= $magTol
                && $distance <= $distTol
                && $timeDelta <= $timeTol
                && $depthDelta <= $depthTol;

            $score = ($distance / max($distTol, 0.001))
                + ($magDelta / max($magTol, 0.001))
                + ($timeDelta / max($timeTol, 1))
                + ($depthDelta / max($depthTol, 0.001));

            if ($score < $bestScore) {
                $bestScore = $score;
                $best = [
                    'event' => $event,
                    'method' => $confident ? 'spatiotemporal' : 'fuzzy_candidate',
                ];
            }
        }

        return $best;
    }

    private function createEventFromObservation(EarthquakeObservation $observation): EarthquakeEvent
    {
        $fingerprint = hash('sha256', implode('|', [
            'event',
            $observation->source_event_id ?? 'noid',
            Carbon::parse($observation->occurred_at)->utc()->toIso8601String(),
            number_format(round((float) $observation->latitude, 2), 2, '.', ''),
            number_format(round((float) $observation->longitude, 2), 2, '.', ''),
            number_format((float) $observation->magnitude, 1, '.', ''),
            number_format((float) $observation->depth_km, 1, '.', ''),
            $observation->source_key,
        ]));

        // Jika fingerprint event sudah ada (race / re-ingest), pakai yang ada.
        $existing = EarthquakeEvent::query()
            ->where('fingerprint', $fingerprint)
            ->lockForUpdate()
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $alertStatus = match ($observation->source_role) {
            'early_detection' => 'preliminary',
            'disseminated', 'latest', 'felt' => 'confirmed',
            'history', 'significant' => 'confirmed',
            default => 'uncertain',
        };

        return EarthquakeEvent::create([
            'fingerprint' => $fingerprint,
            'bmkg_datetime' => $observation->occurred_at,
            'latitude' => $observation->latitude,
            'longitude' => $observation->longitude,
            'magnitude' => $observation->magnitude,
            'depth_km' => $observation->depth_km,
            'region' => $observation->region ?: 'Unknown',
            'potency' => $observation->potency,
            'felt' => $observation->felt,
            'shakemap_file' => $observation->shakemap_file,
            'shakemap_url' => $observation->shakemap_url,
            'source_feed' => $observation->source_key,
            'raw_payload' => $observation->raw_payload,
            'alert_status' => $alertStatus,
            'primary_source_key' => $observation->source_key,
            'data_quality' => $observation->data_quality,
            'official_event_ids' => array_values(array_filter([$observation->source_event_id])),
            'narrative' => $observation->narrative ?? $observation->headline,
            'parameter_variants' => [],
            'is_stale' => false,
            'first_seen_at' => now(),
            'last_updated_at' => now(),
        ]);
    }

    /**
     * Pilih parameter utama berdasarkan kualitas/role; simpan semua variasi per sumber.
     * Tidak menimpa observation InaTEWS dengan Open Data atau sebaliknya.
     *
     * @return array{0: bool, 1: bool} [parametersChanged, eventUpdated]
     */
    public function refreshEventFromObservations(EarthquakeEvent $event): array
    {
        $observations = EarthquakeObservation::query()
            ->where('earthquake_event_id', $event->id)
            ->orderBy('id')
            ->get();

        if ($observations->isEmpty()) {
            return [false, false];
        }

        $priorities = config('bmkg.role_priority', []);

        $primary = $observations->sortByDesc(function (EarthquakeObservation $obs) use ($priorities) {
            $roleScore = (int) ($priorities[$obs->source_role] ?? 0);
            $qualityBonus = match ($obs->data_quality) {
                'confirmed' => 20,
                'felt' => 15,
                'preliminary' => 5,
                'reference' => 10,
                default => 0,
            };
            $richness = ($obs->felt ? 4 : 0)
                + ($obs->potency ? 3 : 0)
                + ($obs->narrative ? 2 : 0)
                + ($obs->shakemap_file ? 2 : 0)
                + ($obs->headline ? 1 : 0);

            return ($roleScore * 100) + ($qualityBonus * 10) + $richness;
        })->first();

        $variants = [];
        $officialIds = [];

        foreach ($observations as $obs) {
            if ($obs->source_event_id) {
                $officialIds[] = $obs->source_event_id;
            }

            $variants[$obs->source_key] = [
                'source_key' => $obs->source_key,
                'source_group' => $obs->source_group,
                'source_role' => $obs->source_role,
                'source_event_id' => $obs->source_event_id,
                'occurred_at' => optional($obs->occurred_at)?->toIso8601String(),
                'fetched_at' => optional($obs->fetched_at)?->toIso8601String(),
                'latitude' => $obs->latitude,
                'longitude' => $obs->longitude,
                'magnitude' => $obs->magnitude,
                'depth_km' => $obs->depth_km,
                'region' => $obs->region,
                'potency' => $obs->potency,
                'felt' => $obs->felt,
                'data_quality' => $obs->data_quality,
            ];
        }

        $before = [
            'magnitude' => (float) $event->magnitude,
            'latitude' => (float) $event->latitude,
            'longitude' => (float) $event->longitude,
            'depth_km' => (float) $event->depth_km,
            'bmkg_datetime' => optional($event->bmkg_datetime)?->toIso8601String(),
        ];

        $alertStatus = $this->resolveAlertStatus($event, $observations, $primary);

        $event->fill([
            'bmkg_datetime' => $primary->occurred_at,
            'latitude' => $primary->latitude,
            'longitude' => $primary->longitude,
            'magnitude' => $primary->magnitude,
            'depth_km' => $primary->depth_km,
            'region' => $primary->region ?: $event->region,
            'potency' => $primary->potency ?? $event->potency,
            'felt' => $primary->felt ?? $event->felt,
            'shakemap_file' => $primary->shakemap_file ?? $event->shakemap_file,
            'shakemap_url' => $primary->shakemap_url ?? $event->shakemap_url,
            'source_feed' => $primary->source_key,
            'primary_source_key' => $primary->source_key,
            'data_quality' => $primary->data_quality,
            'narrative' => $primary->narrative ?? $primary->headline ?? $event->narrative,
            'official_event_ids' => array_values(array_unique($officialIds)),
            'parameter_variants' => $variants,
            'alert_status' => $alertStatus,
            'is_stale' => false,
            'raw_payload' => $primary->raw_payload,
        ]);

        $parametersChanged = abs($before['magnitude'] - (float) $event->magnitude) >= 0.05
            || abs($before['latitude'] - (float) $event->latitude) >= 0.01
            || abs($before['longitude'] - (float) $event->longitude) >= 0.01
            || abs($before['depth_km'] - (float) $event->depth_km) >= 1.0
            || $before['bmkg_datetime'] !== optional($event->bmkg_datetime)?->toIso8601String();

        $eventUpdated = $event->isDirty() || $parametersChanged;

        if ($eventUpdated) {
            if ($parametersChanged && $event->notified_at !== null && $alertStatus !== 'uncertain') {
                $event->alert_status = 'updated';
            }
            if ($parametersChanged) {
                $event->parameters_updated_at = now();
            }
            $event->last_updated_at = now();
            $event->save();
        }

        return [$parametersChanged, $eventUpdated];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, EarthquakeObservation>  $observations
     */
    private function resolveAlertStatus(
        EarthquakeEvent $event,
        $observations,
        EarthquakeObservation $primary
    ): string {
        if ($observations->contains(fn ($o) => $o->match_status === 'candidate')) {
            return 'uncertain';
        }

        if ($observations->contains(fn ($o) => in_array($o->source_role, ['disseminated', 'latest', 'felt'], true))) {
            return $event->notified_at && $event->alert_status === 'updated' ? 'updated' : 'confirmed';
        }

        if ($primary->source_role === 'early_detection') {
            return 'preliminary';
        }

        if ($observations->count() === 1 && $primary->source_role === 'history') {
            return 'confirmed';
        }

        return $event->alert_status ?: 'preliminary';
    }
}
