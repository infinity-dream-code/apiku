<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SimulateDemoEarthquakeRequest;
use App\Http\Resources\EarthquakeEventResource;
use App\Services\Demo\DemoEarthquakeService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class DemoEarthquakeController extends Controller
{
    public function __construct(
        private readonly DemoEarthquakeService $demoEarthquakeService,
    ) {
    }

    public function status(Request $request): JsonResponse
    {
        return ApiResponse::success([
            'enabled' => $this->demoEarthquakeService->isEnabled(),
            'modes' => ['near_me', 'clone_latest'],
            'defaults' => [
                'magnitude' => (float) config('selamet.demo.default_magnitude', 5.0),
                'offset_km' => (float) config('selamet.demo.default_offset_km', 15),
                'depth_km' => (float) config('selamet.demo.default_depth_km', 10),
            ],
            'note' => 'Mode demo hanya untuk uji. Membuat gempa palsu dekat lokasi Anda agar tidak perlu ke lokasi gempa sungguhan.',
            'user_has_location' => $request->user()->last_known_latitude !== null
                && $request->user()->last_known_longitude !== null,
        ]);
    }

    public function simulate(SimulateDemoEarthquakeRequest $request): JsonResponse
    {
        try {
            $result = $this->demoEarthquakeService->simulateNearUser(
                $request->user(),
                $request->validated()
            );
        } catch (RuntimeException $e) {
            $status = str_contains($e->getMessage(), 'dimatikan') ? 403 : 422;

            return ApiResponse::error($e->getMessage(), $status);
        }

        $event = $result['event'];

        return ApiResponse::success([
            'mode' => $result['mode'],
            'demo' => true,
            'earthquake' => new EarthquakeEventResource($event),
            'hint' => 'Gempa demo sudah dibuat dekat lokasi Anda. Cek notifikasi / GET safety-confirmations & earthquakes/latest. Ini simulasi, bukan data BMKG sungguhan.',
        ], 'Gempa demo berhasil dibuat', 201);
    }
}
