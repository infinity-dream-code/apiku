<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\UpdateLocationRequest;
use App\Models\UserLocation;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LocationController extends Controller
{
    public function store(UpdateLocationRequest $request): JsonResponse
    {
        $user = $request->user();
        $recordedAt = $request->date('recorded_at') ?? now();

        $location = DB::transaction(function () use ($request, $user, $recordedAt) {
            $location = UserLocation::create([
                'user_id' => $user->id,
                'latitude' => $request->input('latitude'),
                'longitude' => $request->input('longitude'),
                'accuracy_m' => $request->input('accuracy_m'),
                'recorded_at' => $recordedAt,
                'source' => 'app',
            ]);

            $user->forceFill([
                'last_known_latitude' => $request->input('latitude'),
                'last_known_longitude' => $request->input('longitude'),
                'last_location_accuracy_m' => $request->input('accuracy_m'),
                'last_location_at' => $recordedAt,
            ])->save();

            return $location;
        });

        return ApiResponse::success([
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
            'accuracy_m' => $location->accuracy_m,
            'recorded_at' => optional($location->recorded_at)?->toIso8601String(),
        ], 'Lokasi diperbarui');
    }

    public function latest(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->last_known_latitude === null || $user->last_known_longitude === null) {
            return ApiResponse::success(null, 'Belum ada lokasi tersimpan');
        }

        return ApiResponse::success([
            'latitude' => $user->last_known_latitude,
            'longitude' => $user->last_known_longitude,
            'accuracy_m' => $user->last_location_accuracy_m,
            'recorded_at' => optional($user->last_location_at)?->toIso8601String(),
        ]);
    }
}
