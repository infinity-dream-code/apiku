<?php

namespace App\Jobs;

use App\Models\CheckIn;
use App\Models\DeviceToken;
use App\Services\Notification\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendCheckInFcmJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $checkInId,
        public readonly string $kind = 'prompt', // prompt | warning
    ) {
    }

    public function handle(FcmService $fcm): void
    {
        $checkIn = CheckIn::query()->with('user')->find($this->checkInId);

        if ($checkIn === null || ! $checkIn->isPending()) {
            return;
        }

        $warningHours = (int) config('selamet.check_in.warning_after_hours', 36);
        $emergencyHours = (int) config('selamet.check_in.emergency_after_warning_hours', 6);

        if ($this->kind === 'warning') {
            $title = 'SELAMET: belum ada jawaban';
            $body = "Kamu belum menjawab pertanyaan harian. Kalau masih belum menjawab dalam {$emergencyHours} jam lagi, kontak darurat akan dikabari. Ini hanya pengingat, bukan tanda bahaya.";
            $type = 'check_in_warning';
        } else {
            $title = 'SELAMET: pantau kondisi';
            $body = $checkIn->question.' Ketuk Ya atau Tidak. Kalau belum dijawab dalam '.$warningHours.' jam, kami akan ingatkan lagi.';
            $type = 'check_in_prompt';
        }

        $data = [
            'type' => $type,
            'check_in_id' => (string) $checkIn->id,
            'question' => (string) $checkIn->question,
            'options' => 'YA,TIDAK',
            'warning_after_hours' => (string) $warningHours,
            'emergency_after_warning_hours' => (string) $emergencyHours,
        ];

        $tokens = DeviceToken::query()
            ->where('user_id', $checkIn->user_id)
            ->where('is_active', true)
            ->get();

        if ($tokens->isEmpty()) {
            Log::channel('fcm')->info('Check-in FCM dilewati: tidak ada device token', [
                'check_in_id' => $checkIn->id,
            ]);

            return;
        }

        $sent = 0;
        $failed = 0;

        foreach ($tokens as $token) {
            $result = $fcm->sendToToken(
                $token->token,
                $title,
                $body,
                $data,
                androidChannelId: 'selamet_check_in_v2',
            );

            if ($result['success']) {
                $sent++;
                $token->forceFill(['last_used_at' => now()])->save();
            } else {
                $failed++;
                Log::channel('fcm')->warning('Check-in FCM gagal ke token', [
                    'check_in_id' => $checkIn->id,
                    'device_token_id' => $token->id,
                    'kind' => $this->kind,
                    'error' => $result['error'],
                ]);
            }

            if ($result['invalid_token']) {
                $fcm->invalidateToken($token);
            }
        }

        Log::channel('fcm')->info('Check-in FCM selesai', [
            'check_in_id' => $checkIn->id,
            'kind' => $this->kind,
            'sent' => $sent,
            'failed' => $failed,
        ]);
    }
}
