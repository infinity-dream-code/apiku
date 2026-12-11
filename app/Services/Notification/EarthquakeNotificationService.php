<?php

namespace App\Services\Notification;

use App\Models\DeviceToken;
use App\Models\EarthquakeEvent;
use App\Models\EarthquakeNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class EarthquakeNotificationService
{
    public const TYPE_ALERT = 'earthquake_alert';

    /**
     * Create a pending notification row if not already exists (dedupe).
     */
    public function createPending(
        EarthquakeEvent $event,
        User $user,
        string $matchType,
        float $distanceKm,
        ?DeviceToken $deviceToken = null
    ): ?EarthquakeNotification {
        $title = sprintf('Gempa M%s', number_format((float) $event->magnitude, 1));
        $body = $this->buildBody($event, $matchType, $distanceKm);

        $timeoutHours = (int) config('selamet.safety_no_response_hours', 6);

        $payload = [
            'type' => self::TYPE_ALERT,
            'earthquake_event_id' => (string) $event->id,
            'magnitude' => (string) $event->magnitude,
            'region' => (string) $event->region,
            'match_type' => $matchType,
            'distance_km' => (string) $distanceKm,
            'datetime' => optional($event->bmkg_datetime)?->toIso8601String(),
            'safety_timeout_hours' => (string) $timeoutHours,
            'safety_timeout_note' => "Konfirmasi AMAN atau BUTUH_BANTUAN. Jika tidak direspons dalam {$timeoutHours} jam, kontak darurat akan diberi tahu (bukan bukti kecelakaan).",
        ];

        return DB::transaction(function () use ($event, $user, $deviceToken, $matchType, $distanceKm, $title, $body, $payload) {
            $existing = EarthquakeNotification::query()
                ->where('earthquake_event_id', $event->id)
                ->where('user_id', $user->id)
                ->where('notification_type', self::TYPE_ALERT)
                ->lockForUpdate()
                ->first();

            if ($existing !== null) {
                return null;
            }

            return EarthquakeNotification::create([
                'earthquake_event_id' => $event->id,
                'user_id' => $user->id,
                'device_token_id' => $deviceToken?->id,
                'notification_type' => self::TYPE_ALERT,
                'match_type' => $matchType,
                'distance_km' => $distanceKm,
                'title' => $title,
                'body' => $body,
                'payload' => $payload,
                'status' => 'pending',
            ]);
        });
    }

    public function buildBody(EarthquakeEvent $event, string $matchType, float $distanceKm): string
    {
        $region = $event->region;
        $distance = number_format($distanceKm, 1);
        $hours = (int) config('selamet.safety_no_response_hours', 6);

        if ($matchType === 'felt_region') {
            $base = "{$region}. Ada indikasi wilayah terdampak (~{$distance} km dari episentrum).";
        } else {
            $base = "{$region}. Estimasi jarak ~{$distance} km dari episentrum — estimasi kedekatan, bukan kepastian bahaya.";
        }

        return $base." Ketuk Aman atau Butuh Bantuan. Jika belum dijawab dalam {$hours} jam, kontak darurat akan dikabari.";
    }
}
