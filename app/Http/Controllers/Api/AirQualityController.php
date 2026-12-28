<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\NearbyQueryRequest;
use App\Services\Health\AirQualityService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class AirQualityController extends Controller
{
    public function __construct(
        private readonly AirQualityService $airQualityService,
    ) {
    }

    public function current(NearbyQueryRequest $request): JsonResponse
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
            $data = $this->airQualityService->current((float) $lat, (float) $lon);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 502);
        }

        return ApiResponse::success($data);
    }
}
