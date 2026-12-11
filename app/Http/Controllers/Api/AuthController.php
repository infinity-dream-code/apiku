<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LoginRequest;
use App\Http\Requests\Api\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\OtpCode;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $phone = $request->string('phone')->toString();

        if ((bool) config('selamet.otp.required_on_register', true)) {
            $ok = $this->otpService->consumeVerificationToken(
                $phone,
                OtpCode::PURPOSE_REGISTER,
                $request->input('verification_token'),
            );

            if (! $ok) {
                return ApiResponse::error(
                    'Token OTP tidak valid atau sudah kadaluarsa. Verifikasi OTP ulang.',
                    422
                );
            }
        }

        $user = User::create([
            'name' => $request->string('name')->toString(),
            'phone' => $phone,
            'password' => $request->string('password')->toString(),
        ]);

        $token = $user->createToken('mobile')->plainTextToken;

        return ApiResponse::success([
            'user' => new UserResource($user),
            'token' => $token,
        ], 'Registrasi berhasil', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::where('phone', $request->string('phone')->toString())->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'phone' => ['Nomor HP atau password salah.'],
            ]);
        }

        if (! $user->is_active) {
            return ApiResponse::error('Akun tidak aktif.', 403);
        }

        $deviceName = $request->input('device_name', 'mobile');
        $token = $user->createToken($deviceName)->plainTextToken;

        return ApiResponse::success([
            'user' => new UserResource($user),
            'token' => $token,
        ], 'Login berhasil');
    }

    public function me(Request $request): JsonResponse
    {
        return ApiResponse::success(new UserResource($request->user()));
    }

    public function logout(Request $request): JsonResponse
    {
        $accessToken = $request->user()->currentAccessToken();

        if ($accessToken) {
            $accessToken->delete();
        }

        return ApiResponse::success(null, 'Logout berhasil');
    }
}
