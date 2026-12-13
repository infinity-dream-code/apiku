<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EarthquakeEvent;
use App\Models\EarthquakeObservation;
use App\Services\Bmkg\EarthquakeSourceHealthService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class EarthquakeMonitoringController extends Controller
{
    public function sources(EarthquakeSourceHealthService $healthService): JsonResponse
    {
        $sources = $healthService->snapshot();
        $healthy = count(array_filter($sources, fn ($s) => ($s['status'] ?? '') === 'healthy'));
        $down = count(array_filter($sources, fn ($s) => ($s['status'] ?? '') === 'down'));

        return ApiResponse::success([
            'sources' => $sources,
            'summary' => [
                'total_sources' => count($sources),
                'healthy' => $healthy,
                'degraded' => count(array_filter($sources, fn ($s) => ($s['status'] ?? '') === 'degraded')),
                'down' => $down,
                'all_sources_down' => $down === count($sources) && count($sources) > 0,
                'unmatched_observations' => EarthquakeObservation::query()
                    ->where('match_status', 'unmatched')
                    ->count(),
                'candidate_observations' => EarthquakeObservation::query()
                    ->where('match_status', 'candidate')
                    ->count(),
                'stale_events' => EarthquakeEvent::query()->where('is_stale', true)->count(),
            ],
            'disclaimer' => config('bmkg.disclaimer'),
        ], 'Status sumber pemantauan gempa');
    }
}
