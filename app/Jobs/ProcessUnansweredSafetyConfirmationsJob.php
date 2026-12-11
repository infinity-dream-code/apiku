<?php

namespace App\Jobs;

use App\Models\SafetyConfirmation;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessUnansweredSafetyConfirmationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $hours = max(1, (int) config('selamet.safety_no_response_hours', 6));
        $deadline = now()->subHours($hours);

        $pending = SafetyConfirmation::query()
            ->where('status', SafetyConfirmation::STATUS_PENDING)
            ->whereNull('no_response_notified_at')
            ->whereNull('responded_at')
            ->where('created_at', '<=', $deadline)
            ->orderBy('id')
            ->limit(200)
            ->get();

        Log::channel('sos')->info('Cek konfirmasi tanpa respons', [
            'hours' => $hours,
            'found' => $pending->count(),
        ]);

        foreach ($pending as $confirmation) {
            // Tandai dulu agar tidak double-dispatch jika job overlap.
            $confirmation->forceFill([
                'no_response_notified_at' => now(),
            ])->save();

            NotifyEmergencyContactsJob::dispatch(
                userId: $confirmation->user_id,
                reason: 'no_response',
                safetyConfirmationId: $confirmation->id,
            );
        }
    }
}
