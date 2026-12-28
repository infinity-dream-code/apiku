<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\NearbyQueryRequest;
use App\Services\Health\FaskesService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class FaskesController extends Controller
{
    public function __construct(
        private readonly FaskesService $faskesService,
    ) {
    }

    public function nearby(NearbyQueryRequest $request): JsonResponse
    {
        $user = $request->user();
        $lat = $request->input('latitude', $user->last_known_latitude);
        $lon = $request->input('longitude', $user->last_known_longitude);

        if ($lat === null || $lon === null) {
            return ApiResponse::error(
                'Lokasi diperlukan. Kirim latitude/longitude atau update lokasi dulu.',
                422
            );
        }

        try {
            $items = $this->faskesService->nearby(
                (float) $lat,
                (float) $lon,
                $request->integer('radius_m') ?: null,
                $request->input('type')
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 502);
        }

        return ApiResponse::success([
            'items' => $items,
            'center' => [
                'latitude' => (float) $lat,
                'longitude' => (float) $lon,
            ],
            'disclaimer' => 'Data dari OpenStreetMap. Bukan jaminan ketersediaan IGD/realtime.',
        ]);
    }
}
