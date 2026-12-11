<?php

namespace App\Services\Safety;

use App\Jobs\NotifyEmergencyContactsJob;
use App\Models\SafetyConfirmation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SafetyConfirmationService
{
    /**
     * Ensure a BELUM_MERESPONS row exists (e.g. after earthquake alert).
     * Absence of response is NOT proof of accident.
     */
    public function ensurePending(User $user, int $earthquakeEventId): SafetyConfirmation
    {
        return SafetyConfirmation::query()->firstOrCreate(
            [
                'user_id' => $user->id,
                'earthquake_event_id' => $earthquakeEventId,
            ],
            [
                'status' => SafetyConfirmation::STATUS_PENDING,
            ]
        );
    }

    /**
     * @param  array{
     *   earthquake_event_id: int,
     *   status: string,
     *   latitude?: float|int|string|null,
     *   longitude?: float|int|string|null,
     *   note?: string|null
     * }  $data
     */
    public function respond(User $user, array $data): SafetyConfirmation
    {
        $confirmation = DB::transaction(function () use ($user, $data) {
            $confirmation = SafetyConfirmation::query()
                ->where('user_id', $user->id)
                ->where('earthquake_event_id', $data['earthquake_event_id'])
                ->lockForUpdate()
                ->first();

            if ($confirmation === null) {
                $confirmation = new SafetyConfirmation([
                    'user_id' => $user->id,
                    'earthquake_event_id' => $data['earthquake_event_id'],
                ]);
            }

            $confirmation->fill([
                'status' => $data['status'],
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'note' => $data['note'] ?? null,
                'responded_at' => now(),
            ]);
            $confirmation->save();

            return $confirmation;
        });

        if ($confirmation->status === SafetyConfirmation::STATUS_NEED_HELP) {
            NotifyEmergencyContactsJob::dispatch(
                userId: $user->id,
                reason: 'need_help',
                safetyConfirmationId: $confirmation->id,
            );
        }

        return $confirmation->refresh();
    }

    public function statusFor(User $user, int $earthquakeEventId): array
    {
        $confirmation = SafetyConfirmation::query()
            ->where('user_id', $user->id)
            ->where('earthquake_event_id', $earthquakeEventId)
            ->first();

        $hours = (int) config('selamet.safety_no_response_hours', 6);

        return [
            'earthquake_event_id' => $earthquakeEventId,
            'status' => $confirmation?->status ?? SafetyConfirmation::STATUS_PENDING,
            'responded_at' => optional($confirmation?->responded_at)?->toIso8601String(),
            'emergency_notified_at' => optional($confirmation?->emergency_notified_at)?->toIso8601String(),
            'no_response_notified_at' => optional($confirmation?->no_response_notified_at)?->toIso8601String(),
            'safety_timeout_hours' => $hours,
            'id' => $confirmation?->id,
        ];
    }
}
