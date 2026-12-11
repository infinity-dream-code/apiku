<?php

namespace App\Services\Sos;

use App\Jobs\NotifyEmergencyContactsJob;
use App\Models\SosReport;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class SosReportService
{
    /**
     * @param  array{
     *   trigger_type: string,
     *   latitude: float|int|string,
     *   longitude: float|int|string,
     *   location_accuracy_m?: float|int|string|null,
     *   location_updated_at?: string|null,
     *   earthquake_event_id?: int|null,
     *   message?: string|null
     * }  $data
     */
    public function create(User $user, array $data): SosReport
    {
        $report = DB::transaction(function () use ($user, $data) {
            $report = SosReport::create([
                'user_id' => $user->id,
                'earthquake_event_id' => $data['earthquake_event_id'] ?? null,
                'trigger_type' => $data['trigger_type'],
                'status' => SosReport::STATUS_NOTIFYING,
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'location_accuracy_m' => $data['location_accuracy_m'] ?? null,
                'location_updated_at' => $data['location_updated_at'] ?? now(),
                'message' => $data['message'] ?? null,
                'reported_at' => now(),
            ]);

            $user->forceFill([
                'last_known_latitude' => $data['latitude'],
                'last_known_longitude' => $data['longitude'],
                'last_location_accuracy_m' => $data['location_accuracy_m'] ?? $user->last_location_accuracy_m,
                'last_location_at' => $data['location_updated_at'] ?? now(),
            ])->save();

            return $report;
        });

        NotifyEmergencyContactsJob::dispatch(
            userId: $user->id,
            reason: 'sos',
            sosReportId: $report->id,
        );

        return $report;
    }
}
