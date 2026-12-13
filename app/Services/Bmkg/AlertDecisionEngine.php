<?php

namespace App\Services\Bmkg;

use App\Models\EarthquakeEvent;
use Illuminate\Support\Facades\Log;

class AlertDecisionEngine
{
    /**
     * Decide whether Selamet should trigger user matching / notification.
     * Parameter updates alone must not create a new alarm by default.
     *
     * @return array{should_notify: bool, reason: string}
     */
    public function decide(EarthquakeEvent $event, bool $wasCreated, bool $parametersChanged = false): array
    {
        $cfg = config('bmkg.alert', []);

        if ($event->notified_at !== null) {
            if ($parametersChanged && ! ($cfg['notify_on_parameter_update'] ?? false)) {
                return [
                    'should_notify' => false,
                    'reason' => 'already_notified_skip_parameter_update',
                ];
            }

            if (! ($cfg['notify_on_parameter_update'] ?? false)) {
                return [
                    'should_notify' => false,
                    'reason' => 'already_notified',
                ];
            }
        }

        if (! $wasCreated && ! ($cfg['notify_on_parameter_update'] ?? false)) {
            return [
                'should_notify' => false,
                'reason' => 'existing_event_no_realert',
            ];
        }

        $minMagnitude = (float) ($cfg['min_magnitude'] ?? 3.0);
        if ((float) $event->magnitude < $minMagnitude) {
            return [
                'should_notify' => false,
                'reason' => 'below_min_magnitude',
            ];
        }

        $status = (string) $event->alert_status;

        $allowed = match ($status) {
            'preliminary' => (bool) ($cfg['notify_preliminary'] ?? true),
            'confirmed', 'disseminated' => (bool) ($cfg['notify_confirmed'] ?? true),
            'updated' => (bool) ($cfg['notify_on_parameter_update'] ?? false),
            'uncertain' => (bool) ($cfg['notify_uncertain'] ?? false),
            default => false,
        };

        if (! $allowed) {
            return [
                'should_notify' => false,
                'reason' => 'alert_status_blocked:'.$status,
            ];
        }

        // History-only sources should not auto-alarm unless explicitly enabled.
        if (
            $event->primary_source_key === 'gempaql'
            && ! ($cfg['notify_history_only'] ?? false)
            && $wasCreated
        ) {
            $hasNonHistory = $event->observations()
                ->where('source_role', '!=', 'history')
                ->exists();

            if (! $hasNonHistory) {
                return [
                    'should_notify' => false,
                    'reason' => 'history_only_reference',
                ];
            }
        }

        Log::channel('bmkg')->info('AlertDecision: notify', [
            'event_id' => $event->id,
            'alert_status' => $status,
            'magnitude' => $event->magnitude,
            'disclaimer' => config('bmkg.disclaimer'),
        ]);

        return [
            'should_notify' => true,
            'reason' => 'eligible',
        ];
    }

    public function markNotified(EarthquakeEvent $event): void
    {
        if ($event->notified_at === null) {
            $event->forceFill(['notified_at' => now()])->save();
        }
    }
}
