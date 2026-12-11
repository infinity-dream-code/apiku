<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreDeviceTokenRequest;
use App\Models\DeviceToken;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DeviceTokenController extends Controller
{
    public function store(StoreDeviceTokenRequest $request): JsonResponse
    {
        $user = $request->user();
        $tokenValue = $request->string('token')->toString();

        $deviceToken = DeviceToken::query()->where('token', $tokenValue)->first();

        if ($deviceToken !== null) {
            $deviceToken->fill([
                'user_id' => $user->id,
                'platform' => $request->string('platform')->toString(),
                'device_name' => $request->input('device_name'),
                'app_version' => $request->input('app_version'),
                'is_active' => true,
                'invalidated_at' => null,
                'last_used_at' => now(),
            ])->save();
        } else {
            $deviceToken = DeviceToken::create([
                'user_id' => $user->id,
                'token' => $tokenValue,
                'platform' => $request->string('platform')->toString(),
                'device_name' => $request->input('device_name'),
                'app_version' => $request->input('app_version'),
                'is_active' => true,
                'last_used_at' => now(),
            ]);
        }

        return ApiResponse::success([
            'id' => $deviceToken->id,
            'platform' => $deviceToken->platform,
            'is_active' => $deviceToken->is_active,
        ], 'Token perangkat disimpan');
    }

    public function destroy(Request $request): JsonResponse
    {
        $request->validate([
            'token' => ['required', 'string', 'max:512'],
        ]);

        $deviceToken = DeviceToken::query()
            ->where('user_id', $request->user()->id)
            ->where('token', $request->string('token')->toString())
            ->first();

        if ($deviceToken !== null) {
            $deviceToken->markInvalid();
        }

        return ApiResponse::success(null, 'Token perangkat dinonaktifkan');
    }
}
