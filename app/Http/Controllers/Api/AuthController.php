<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ChangePasswordRequest;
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
use RuntimeException;

class AuthController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $phone = $request->string('phone')->toString();
        $otpRequired = (bool) config('selamet.otp.required_on_register', true);

        $user = User::create([
            'name' => $request->string('name')->toString(),
            'phone' => $phone,
            'password' => $request->string('password')->toString(),
            'phone_verified_at' => $otpRequired ? null : now(),
        ]);

        if (! $otpRequired) {
            $token = $user->createToken('mobile')->plainTextToken;

            return ApiResponse::success([
                'user' => new UserResource($user),
                'token' => $token,
                'otp_required' => false,
            ], 'Registrasi berhasil', 201);
        }

        try {
            $otp = $this->otpService->send($phone, OtpCode::PURPOSE_REGISTER);
        } catch (RuntimeException $e) {
            // Akun sudah dibuat; user bisa minta ulang OTP.
            return ApiResponse::success([
                'user' => new UserResource($user),
                'token' => null,
                'otp_required' => true,
                'otp_sent' => false,
                'otp_error' => $e->getMessage(),
            ], 'Akun dibuat, tetapi OTP gagal dikirim. Minta ulang via /auth/otp/send.', 201);
        }

        return ApiResponse::success([
            'user' => new UserResource($user),
            'token' => null,
            'otp_required' => true,
            'otp_sent' => true,
            'otp' => $otp,
        ], 'Registrasi diterima. Masukkan kode OTP dari WhatsApp untuk mengaktifkan akun.', 201);
    }

    public function login(LoginRequest $request): JsonResponse
    {
        $user = User::whereIn('phone', \App\Support\PhoneNumber::lookupVariants($request->string('phone')->toString()))->first();

        if (! $user || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'phone' => ['Nomor HP atau password salah.'],
            ]);
        }

        if (! $user->is_active) {
            return ApiResponse::error('Akun tidak aktif.', 403);
        }

        if ((bool) config('selamet.otp.required_on_register', true) && $user->phone_verified_at === null) {
            return ApiResponse::error(
                'Nomor HP belum diverifikasi. Minta OTP lalu verifikasi dulu.',
                403,
                [
                    'otp_required' => true,
                    'phone' => $user->phone,
                    'purpose' => OtpCode::PURPOSE_REGISTER,
                ]
            );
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

    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! Hash::check($request->string('current_password')->toString(), $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => ['Password saat ini salah.'],
            ]);
        }

        $user->forceFill([
            'password' => $request->string('password')->toString(),
        ])->save();

        // Cabut sesi lain; token request ini tetap aktif.
        $currentId = $user->currentAccessToken()?->id;
        $user->tokens()
            ->when($currentId !== null, fn ($q) => $q->where('id', '!=', $currentId))
            ->delete();

        return ApiResponse::success(null, 'Password berhasil diubah.');
    }
}
