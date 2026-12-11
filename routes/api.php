<?php

use App\Http\Controllers\Api\ApiDocsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CheckInController;
use App\Http\Controllers\Api\DemoEarthquakeController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\EarthquakeController;
use App\Http\Controllers\Api\EmergencyContactController;
use App\Http\Controllers\Api\LocationController;
use App\Http\Controllers\Api\OtpController;
use App\Http\Controllers\Api\SafetyConfirmationController;
use App\Http\Controllers\Api\SosReportController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('docs', [ApiDocsController::class, 'ui']);
    Route::get('docs/openapi.json', [ApiDocsController::class, 'openapi']);

    Route::prefix('auth')->group(function () {
        Route::post('otp/send', [OtpController::class, 'send'])
            ->middleware('throttle:otp');
        Route::post('otp/verify', [OtpController::class, 'verify'])
            ->middleware('throttle:otp');

        Route::post('register', [AuthController::class, 'register'])
            ->middleware('throttle:register');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');

        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::get('me', [AuthController::class, 'me']);
            Route::post('logout', [AuthController::class, 'logout']);
        });
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('earthquakes/latest', [EarthquakeController::class, 'latest']);
        Route::get('earthquakes', [EarthquakeController::class, 'index']);
        Route::get('earthquakes/{id}', [EarthquakeController::class, 'show'])
            ->whereNumber('id');

        Route::post('locations', [LocationController::class, 'store']);
        Route::get('locations/latest', [LocationController::class, 'latest']);

        Route::post('device-tokens', [DeviceTokenController::class, 'store']);
        Route::delete('device-tokens', [DeviceTokenController::class, 'destroy']);

        Route::get('emergency-contacts', [EmergencyContactController::class, 'index']);
        Route::post('emergency-contacts', [EmergencyContactController::class, 'store']);
        Route::put('emergency-contacts/{id}', [EmergencyContactController::class, 'update'])
            ->whereNumber('id');
        Route::delete('emergency-contacts/{id}', [EmergencyContactController::class, 'destroy'])
            ->whereNumber('id');

        Route::post('safety-confirmations', [SafetyConfirmationController::class, 'store'])
            ->middleware('throttle:emergency_notify');
        Route::get('safety-confirmations', [SafetyConfirmationController::class, 'show']);

        Route::post('sos', [SosReportController::class, 'store'])->middleware('throttle:sos');
        Route::get('sos', [SosReportController::class, 'index']);
        Route::get('sos/{id}', [SosReportController::class, 'show'])->whereNumber('id');

        Route::get('check-ins/pending', [CheckInController::class, 'pending']);
        Route::post('check-ins/{id}/respond', [CheckInController::class, 'respond'])
            ->whereNumber('id')
            ->middleware('throttle:emergency_notify');

        // Demo: default OFF, off di production, hanya notify pemanggil.
        Route::get('demo/status', [DemoEarthquakeController::class, 'status']);
        Route::post('demo/earthquakes', [DemoEarthquakeController::class, 'simulate'])
            ->middleware('throttle:demo');
    });
});


