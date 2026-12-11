<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SosReportResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'trigger_type' => $this->trigger_type,
            'reported_at' => optional($this->reported_at)?->toIso8601String(),
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'location_accuracy_m' => $this->location_accuracy_m,
            'location_updated_at' => optional($this->location_updated_at)?->toIso8601String(),
            'earthquake_event_id' => $this->earthquake_event_id,
            'message' => $this->message,
            'emergency_notifications' => $this->whenLoaded('emergencyNotificationLogs', function () {
                return $this->emergencyNotificationLogs->map(function ($log) {
                    return [
                        'contact_name' => $log->emergencyContact?->name,
                        'channel' => $log->channel,
                        'status' => $log->status,
                        'sent_at' => optional($log->sent_at)?->toIso8601String(),
                    ];
                });
            }),
        ];
    }
}
