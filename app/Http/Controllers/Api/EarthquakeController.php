<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\EarthquakeEventResource;
use App\Models\EarthquakeEvent;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EarthquakeController extends Controller
{
    public function latest(): JsonResponse
    {
        $event = EarthquakeEvent::query()
            ->orderByDesc('bmkg_datetime')
            ->orderByDesc('id')
            ->first();

        if ($event === null) {
            return ApiResponse::success(null, 'Belum ada data gempa');
        }

        return ApiResponse::success(new EarthquakeEventResource($event));
    }

    public function index(Request $request): JsonResponse
    {
        $perPage = min(max((int) $request->query('per_page', 15), 1), 50);
        $minMagnitude = $request->query('min_magnitude');

        $query = EarthquakeEvent::query()
            ->orderByDesc('bmkg_datetime')
            ->orderByDesc('id');

        if ($minMagnitude !== null && $minMagnitude !== '' && is_numeric($minMagnitude)) {
            $query->where('magnitude', '>=', (float) $minMagnitude);
        }

        $paginator = $query->paginate($perPage);

        return ApiResponse::success([
            'items' => EarthquakeEventResource::collection($paginator->items()),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
            'attribution' => 'BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)',
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $event = EarthquakeEvent::query()->find($id);

        if ($event === null) {
            return ApiResponse::error('Data gempa tidak ditemukan.', 404);
        }

        return ApiResponse::success(new EarthquakeEventResource($event));
    }
}
