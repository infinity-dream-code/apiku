<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\SendOtpRequest;
use App\Http\Requests\Api\VerifyOtpRequest;
use App\Models\OtpCode;
use App\Services\Otp\OtpService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

class OtpController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {
    }

    public function send(SendOtpRequest $request): JsonResponse
    {
        try {
            $data = $this->otpService->send(
                $request->string('phone')->toString(),
                $request->input('purpose', OtpCode::PURPOSE_REGISTER),
            );
        } catch (RuntimeException $e) {
            $status = str_contains($e->getMessage(), 'Tunggu') ? 429 : 422;

            return ApiResponse::error($e->getMessage(), $status);
        }

        return ApiResponse::success($data, 'OTP dikirim via WhatsApp');
    }

    public function verify(VerifyOtpRequest $request): JsonResponse
    {
        try {
            $data = $this->otpService->verify(
                $request->string('phone')->toString(),
                $request->string('code')->toString(),
                $request->input('purpose', OtpCode::PURPOSE_REGISTER),
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        $message = ($data['access_token'] ?? null)
            ? 'OTP valid. Akun aktif, silakan masuk aplikasi.'
            : 'OTP valid';

        return ApiResponse::success($data, $message);
    }
}
