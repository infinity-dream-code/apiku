<?php

namespace App\Jobs;

use App\Models\EmergencyNotificationLog;
use App\Models\SafetyConfirmation;
use App\Models\SosReport;
use App\Services\Notification\FonnteService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendFonnteMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 5;

    public int $backoff = 60;

    public function __construct(
        public readonly int $logId,
        public readonly ?string $location = null,
    ) {
    }

    public function handle(FonnteService $fonnte): void
    {
        $log = EmergencyNotificationLog::query()->find($this->logId);

        if ($log === null || $log->status === 'sent') {
            return;
        }

        $log->increment('attempts');

        $result = $fonnte->sendMessage($log->target_phone, $log->message, $this->location);

        if ($result['success']) {
            $log->forceFill([
                'status' => 'sent',
                'provider_response' => $result['response'],
                'sent_at' => now(),
            ])->save();

            $this->refreshRelatedStatus($log);

            return;
        }

        $log->forceFill([
            'status' => 'failed',
            'provider_response' => $result['response'] ?? ['error' => $result['error']],
        ])->save();

        Log::channel('fonnte')->warning('SendFonnteMessageJob gagal; akan di-retry jika masih ada attempts', [
            'log_id' => $log->id,
            'error' => $result['error'],
            'attempt' => $log->attempts,
        ]);

        // Lempar exception agar queue melakukan retry.
        throw new \RuntimeException($result['error'] ?? 'FONNTE_SEND_FAILED');
    }

    public function failed(?\Throwable $exception): void
    {
        $log = EmergencyNotificationLog::query()->find($this->logId);

        if ($log === null) {
            return;
        }

        $log->forceFill([
            'status' => 'failed',
            'provider_response' => array_merge(
                is_array($log->provider_response) ? $log->provider_response : [],
                ['final_error' => $exception?->getMessage()]
            ),
        ])->save();

        if ($log->sos_report_id) {
            $pendingOrFailed = EmergencyNotificationLog::query()
                ->where('sos_report_id', $log->sos_report_id)
                ->where('status', '!=', 'sent')
                ->exists();

            $anySent = EmergencyNotificationLog::query()
                ->where('sos_report_id', $log->sos_report_id)
                ->where('status', 'sent')
                ->exists();

            SosReport::query()->whereKey($log->sos_report_id)->update([
                'status' => $anySent ? SosReport::STATUS_NOTIFIED : SosReport::STATUS_FAILED,
            ]);
        }
    }

    private function refreshRelatedStatus(EmergencyNotificationLog $log): void
    {
        if ($log->sos_report_id) {
            $allSent = ! EmergencyNotificationLog::query()
                ->where('sos_report_id', $log->sos_report_id)
                ->where('status', '!=', 'sent')
                ->exists();

            if ($allSent) {
                SosReport::query()->whereKey($log->sos_report_id)->update([
                    'status' => SosReport::STATUS_NOTIFIED,
                ]);
            }
        }

        if ($log->safety_confirmation_id) {
            SafetyConfirmation::query()->whereKey($log->safety_confirmation_id)->update([
                'emergency_notified_at' => now(),
            ]);
        }
    }
}
