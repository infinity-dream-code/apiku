<?php

namespace App\Services\Bmkg;

use App\Models\EarthquakeSourceHealth;
use Carbon\CarbonInterface;

class EarthquakeSourceHealthService
{
    public function for(string $sourceKey): EarthquakeSourceHealth
    {
        return EarthquakeSourceHealth::query()->firstOrCreate(
            ['source_key' => $sourceKey],
            ['status' => 'unknown']
        );
    }

    public function shouldPoll(string $sourceKey, bool $force = false): bool
    {
        if ($force) {
            return true;
        }

        $source = config("bmkg.sources.{$sourceKey}");
        if (! is_array($source) || ! ($source['enabled'] ?? true)) {
            return false;
        }

        $interval = (int) ($source['poll_interval_seconds']
            ?? config('bmkg.poll_interval_seconds', 60));

        $health = $this->for($sourceKey);

        if ($health->last_polled_at === null) {
            return true;
        }

        return $health->last_polled_at->lte(now()->subSeconds(max(1, $interval)));
    }

    /**
     * @param  array{
     *   http_status?: int|null,
     *   latency_ms?: int|null,
     *   event_count?: int,
     *   duplicates?: int,
     *   unmatched?: int,
     *   data_at?: CarbonInterface|null
     * }  $meta
     */
    public function markSuccess(string $sourceKey, array $meta = []): EarthquakeSourceHealth
    {
        $health = $this->for($sourceKey);

        $health->fill([
            'status' => 'healthy',
            'last_polled_at' => now(),
            'last_success_at' => now(),
            'last_http_status' => $meta['http_status'] ?? 200,
            'last_latency_ms' => $meta['latency_ms'] ?? null,
            'last_event_count' => (int) ($meta['event_count'] ?? 0),
            'consecutive_failures' => 0,
            'last_error' => null,
            'events_found_total' => $health->events_found_total + (int) ($meta['event_count'] ?? 0),
            'duplicates_total' => $health->duplicates_total + (int) ($meta['duplicates'] ?? 0),
            'unmatched_total' => $health->unmatched_total + (int) ($meta['unmatched'] ?? 0),
        ]);

        if (($meta['data_at'] ?? null) instanceof CarbonInterface) {
            $health->last_data_at = $meta['data_at'];
        } elseif (($meta['event_count'] ?? 0) > 0) {
            $health->last_data_at = now();
        }

        $health->save();

        return $health;
    }

    public function markFailure(
        string $sourceKey,
        string $error,
        ?int $httpStatus = null,
        ?int $latencyMs = null
    ): EarthquakeSourceHealth {
        $health = $this->for($sourceKey);
        $failures = $health->consecutive_failures + 1;

        $health->fill([
            'status' => $failures >= 3 ? 'down' : 'degraded',
            'last_polled_at' => now(),
            'last_failure_at' => now(),
            'last_http_status' => $httpStatus,
            'last_latency_ms' => $latencyMs,
            'consecutive_failures' => $failures,
            'last_error' => mb_substr($error, 0, 2000),
            'last_event_count' => 0,
        ])->save();

        return $health;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function snapshot(): array
    {
        $rows = [];

        foreach (array_keys(config('bmkg.sources', [])) as $sourceKey) {
            $config = config("bmkg.sources.{$sourceKey}", []);
            $health = $this->for($sourceKey);

            $rows[] = [
                'source_key' => $sourceKey,
                'label' => $config['label'] ?? $sourceKey,
                'group' => $config['group'] ?? null,
                'role' => $config['role'] ?? null,
                'enabled' => (bool) ($config['enabled'] ?? true),
                'poll_interval_seconds' => (int) ($config['poll_interval_seconds'] ?? 60),
                'url' => $config['url'] ?? null,
                'status' => $health->status,
                'last_polled_at' => optional($health->last_polled_at)?->toIso8601String(),
                'last_success_at' => optional($health->last_success_at)?->toIso8601String(),
                'last_failure_at' => optional($health->last_failure_at)?->toIso8601String(),
                'last_data_at' => optional($health->last_data_at)?->toIso8601String(),
                'last_http_status' => $health->last_http_status,
                'last_latency_ms' => $health->last_latency_ms,
                'last_event_count' => $health->last_event_count,
                'consecutive_failures' => $health->consecutive_failures,
                'events_found_total' => $health->events_found_total,
                'duplicates_total' => $health->duplicates_total,
                'unmatched_total' => $health->unmatched_total,
                'last_error' => $health->last_error,
                'is_fresh' => $health->last_success_at !== null
                    && $health->last_success_at->gte(now()->subMinutes(15)),
            ];
        }

        return $rows;
    }
}
