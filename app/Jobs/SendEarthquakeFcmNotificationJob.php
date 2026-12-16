<?php

namespace App\Jobs;

use App\Models\EarthquakeNotification;
use App\Services\Notification\FcmService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendEarthquakeFcmNotificationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 20;

    public function __construct(
        public readonly int $earthquakeNotificationId,
    ) {
    }

    public function handle(FcmService $fcm): void
    {
        $notification = EarthquakeNotification::query()
            ->with('deviceToken')
            ->find($this->earthquakeNotificationId);

        if ($notification === null) {
            return;
        }

        if (in_array($notification->status, ['sent', 'skipped_duplicate'], true)) {
            return;
        }

        $deviceToken = $notification->deviceToken;

        if ($deviceToken === null || ! $deviceToken->is_active) {
            $notification->forceFill([
                'status' => 'failed',
                'error_message' => 'NO_ACTIVE_DEVICE_TOKEN',
            ])->save();

            return;
        }

        $result = $fcm->sendToToken(
            $deviceToken->token,
            $notification->title,
            $notification->body,
            is_array($notification->payload) ? $notification->payload : [],
            androidChannelId: 'selamet_earthquake_v6',
        );

        if ($result['success']) {
            $notification->forceFill([
                'status' => 'sent',
                'provider_message_id' => $result['message_id'],
                'error_message' => null,
                'sent_at' => now(),
            ])->save();

            $deviceToken->forceFill(['last_used_at' => now()])->save();

            Log::channel('fcm')->info('Notifikasi gempa terkirim', [
                'notification_id' => $notification->id,
                'user_id' => $notification->user_id,
            ]);

            return;
        }

        if ($result['invalid_token']) {
            $fcm->invalidateToken($deviceToken);
        }

        $notification->forceFill([
            'status' => 'failed',
            'error_message' => $result['error'],
        ])->save();
    }
}
