<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && ! $user->is_active) {
            optional($user->currentAccessToken())->delete();

            return ApiResponse::error('Akun tidak aktif.', 403);
        }

        if (
            $user !== null
            && (bool) config('selamet.otp.required_on_register', true)
            && $user->phone_verified_at === null
        ) {
            return ApiResponse::error(
                'Nomor HP belum diverifikasi OTP. Selesaikan verifikasi dulu.',
                403
            );
        }

        return $next($request);
    }
}
