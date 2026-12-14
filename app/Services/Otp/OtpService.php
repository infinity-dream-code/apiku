<?php

namespace App\Services\Otp;

use App\Models\OtpCode;
use App\Models\User;
use App\Services\Notification\FonnteService;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use RuntimeException;

class OtpService
{
    public function __construct(
        private readonly FonnteService $fonnte,
    ) {
    }

    /**
     * @return array{phone: string, purpose: string, expires_in_seconds: int, resend_after_seconds: int}
     */
    public function send(string $phone, string $purpose): array
    {
        $phone = PhoneNumber::canonical($phone) ?? PhoneNumber::normalize($phone) ?? '';
        $purpose = $this->normalizePurpose($purpose);

        $cooldown = (int) config('selamet.otp.resend_cooldown_seconds', 60);
        $latest = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->orderByDesc('id')
            ->first();

        if ($latest !== null && $latest->created_at->gt(now()->subSeconds($cooldown))) {
            $wait = $cooldown - $latest->created_at->diffInSeconds(now());

            throw new RuntimeException('Tunggu '.$wait.' detik sebelum meminta OTP lagi.');
        }

        $length = (int) config('selamet.otp.length', 6);
        $code = str_pad((string) random_int(0, (10 ** $length) - 1), $length, '0', STR_PAD_LEFT);
        $ttl = (int) config('selamet.otp.expire_minutes', 5);

        OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->delete();

        OtpCode::create([
            'phone' => $phone,
            'purpose' => $purpose,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes($ttl),
        ]);

        $message = "SELAMET — Kode OTP\n\n"
            ."Kode verifikasi Anda: *{$code}*\n"
            ."Berlaku {$ttl} menit.\n\n"
            .'Jangan bagikan kode ini ke siapa pun.';

        $result = $this->fonnte->sendMessage($phone, $message);

        if (! $result['success']) {
            throw new RuntimeException('Gagal mengirim OTP via WhatsApp: '.($result['error'] ?? 'unknown'));
        }

        return [
            'phone' => $phone,
            'purpose' => $purpose,
            'expires_in_seconds' => $ttl * 60,
            'resend_after_seconds' => $cooldown,
        ];
    }

    /**
     * @return array{phone: string, purpose: string, verification_token: string, token_expires_in_seconds: int}
     */
    public function verify(string $phone, string $code, string $purpose): array
    {
        $phone = PhoneNumber::canonical($phone) ?? PhoneNumber::normalize($phone) ?? '';
        $purpose = $this->normalizePurpose($purpose);
        $maxAttempts = (int) config('selamet.otp.max_attempts', 5);

        $otp = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->orderByDesc('id')
            ->first();

        if ($otp === null) {
            throw new RuntimeException('OTP tidak ditemukan. Minta kode baru.');
        }

        if ($otp->isExpired()) {
            throw new RuntimeException('OTP sudah kadaluarsa. Minta kode baru.');
        }

        if ($otp->attempts >= $maxAttempts) {
            throw new RuntimeException('Terlalu banyak percobaan. Minta kode baru.');
        }

        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');

            throw new RuntimeException('Kode OTP salah.');
        }

        $tokenTtl = (int) config('selamet.otp.verification_token_minutes', 15);
        $verificationToken = Str::random(48);

        $otp->forceFill([
            'verified_at' => now(),
            'verification_token' => $verificationToken,
            'token_expires_at' => now()->addMinutes($tokenTtl),
        ])->save();

        $result = [
            'phone' => $phone,
            'purpose' => $purpose,
            'verification_token' => $verificationToken,
            'token_expires_in_seconds' => $tokenTtl * 60,
            'access_token' => null,
            'user' => null,
        ];

        // Register: setelah OTP benar → aktifkan akun + kasih token login.
        if ($purpose === OtpCode::PURPOSE_REGISTER) {
            $user = User::query()->whereIn('phone', PhoneNumber::lookupVariants($phone))->first();

            if ($user !== null) {
                if ($user->phone_verified_at === null) {
                    $user->forceFill(['phone_verified_at' => now()])->save();
                }

                $result['access_token'] = $user->createToken('mobile')->plainTextToken;
                $result['user'] = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'phone_verified_at' => optional($user->phone_verified_at)?->toIso8601String(),
                ];
            }
        }

        return $result;
    }

    public function consumeVerificationToken(string $phone, string $purpose, ?string $token): bool
    {
        if (! filled($token)) {
            return false;
        }

        $phone = PhoneNumber::canonical($phone) ?? PhoneNumber::normalize($phone) ?? '';
        $purpose = $this->normalizePurpose($purpose);

        $otp = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->where('verification_token', $token)
            ->whereNotNull('verified_at')
            ->orderByDesc('id')
            ->first();

        if ($otp === null || ! $otp->tokenIsValid()) {
            return false;
        }

        // One-time use.
        $otp->forceFill([
            'verification_token' => null,
            'token_expires_at' => now(),
        ])->save();

        return true;
    }

    private function normalizePurpose(string $purpose): string
    {
        $purpose = strtolower(trim($purpose));

        return match ($purpose) {
            OtpCode::PURPOSE_REGISTER,
            OtpCode::PURPOSE_EMERGENCY_CONTACT,
            OtpCode::PURPOSE_LOGIN => $purpose,
            default => OtpCode::PURPOSE_REGISTER,
        };
    }
}
