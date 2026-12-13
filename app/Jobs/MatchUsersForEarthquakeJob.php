<?php

namespace App\Jobs;

use App\Models\DeviceToken;
use App\Models\EarthquakeEvent;
use App\Services\Location\LocationMatcherService;
use App\Services\Notification\EarthquakeNotificationService;
use App\Services\Safety\SafetyConfirmationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class MatchUsersForEarthquakeJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $earthquakeEventId,
        public readonly ?int $onlyUserId = null,
    ) {
    }

    public function handle(
        LocationMatcherService $matcher,
        EarthquakeNotificationService $notificationService,
        SafetyConfirmationService $safetyConfirmationService,
    ): void {
        $event = EarthquakeEvent::query()->find($this->earthquakeEventId);

        if ($event === null) {
            Log::channel('bmkg')->warning('MatchUsers: event tidak ditemukan', [
                'earthquake_event_id' => $this->earthquakeEventId,
            ]);

            return;
        }

        $minMagnitude = (float) config('bmkg.alert.min_magnitude', 3.0);
        if ((float) $event->magnitude < $minMagnitude) {
            Log::channel('bmkg')->info('MatchUsers: dilewati (magnitudo di bawah ambang)', [
                'earthquake_event_id' => $event->id,
                'magnitude' => $event->magnitude,
                'min_magnitude' => $minMagnitude,
            ]);

            return;
        }

        $matches = $matcher->matchUsers($event);

        // Mode demo: batasi hanya ke user pemanggil (jangan broadcast ke user lain).
        if ($this->onlyUserId !== null) {
            $matches = $matches
                ->filter(fn (array $match) => (int) $match['user']->id === $this->onlyUserId)
                ->values();
        }

        Log::channel('bmkg')->info('MatchUsers selesai', [
            'earthquake_event_id' => $event->id,
            'matched_users' => $matches->count(),
            'only_user_id' => $this->onlyUserId,
            'radius_km' => $matcher->radiusForMagnitude((float) $event->magnitude),
        ]);

        foreach ($matches as $match) {
            /** @var \App\Models\User $user */
            $user = $match['user'];

            // BELUM_MERESPONS ≠ bukti kecelakaan; hanya status awal menunggu respons.
            $safetyConfirmationService->ensurePending($user, $event->id);

            $deviceToken = DeviceToken::query()
                ->where('user_id', $user->id)
                ->where('is_active', true)
                ->orderByDesc('last_used_at')
                ->orderByDesc('id')
                ->first();

            $notification = $notificationService->createPending(
                $event,
                $user,
                $match['match_type'],
                $match['distance_km'],
                $deviceToken,
            );

            if ($notification === null) {
                continue;
            }

            if ($deviceToken === null) {
                $notification->forceFill([
                    'status' => 'failed',
                    'error_message' => 'NO_ACTIVE_DEVICE_TOKEN',
                ])->save();

                continue;
            }

            SendEarthquakeFcmNotificationJob::dispatch($notification->id);
        }
    }
}
