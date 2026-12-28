<?php

namespace App\Services\CheckIn;

use App\Jobs\NotifyEmergencyContactsJob;
use App\Jobs\SendCheckInFcmJob;
use App\Models\CheckIn;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class CheckInService
{
    public function todayDate(): Carbon
    {
        return now(config('selamet.check_in.timezone', 'Asia/Jakarta'))->startOfDay();
    }

    public function createDailyForActiveUsers(): int
    {
        if (! config('selamet.check_in.enabled', true)) {
            return 0;
        }

        $question = (string) config('selamet.check_in.question');
        $date = $this->todayDate()->toDateString();
        $created = 0;

        // Token FCM tidak wajib: HP bisa bunyi dari jadwal lokal jam 09:00.
        User::query()
            ->where('is_active', true)
            ->where('check_in_enabled', true)
            ->orderBy('id')
            ->chunkById(200, function ($users) use ($question, $date, &$created) {
                foreach ($users as $user) {
                    $exists = CheckIn::query()
                        ->where('user_id', $user->id)
                        ->whereDate('check_in_date', $date)
                        ->exists();

                    if ($exists) {
                        continue;
                    }

                    $checkIn = CheckIn::create([
                        'user_id' => $user->id,
                        'question' => $question,
                        'status' => CheckIn::STATUS_PENDING,
                        'check_in_date' => $date,
                        'sent_at' => now(),
                    ]);

                    // Sync: jangan tunggu queue worker. Cron shared hosting sering tanpa worker.
                    try {
                        SendCheckInFcmJob::dispatchSync($checkIn->id, 'prompt');
                    } catch (\Throwable $e) {
                        Log::channel('fcm')->warning('Check-in FCM sync gagal', [
                            'check_in_id' => $checkIn->id,
                            'error' => $e->getMessage(),
                        ]);
                        SendCheckInFcmJob::dispatch($checkIn->id, 'prompt');
                    }
                    $created++;
                }
            });

        Log::channel('sos')->info('Check-in harian dibuat', [
            'date' => $date,
            'created' => $created,
        ]);

        return $created;
    }

    /**
     * @param  array{answer: string, latitude?: mixed, longitude?: mixed}  $data
     */
    public function respond(User $user, CheckIn $checkIn, array $data): CheckIn
    {
        if (! $checkIn->isPending()) {
            return $checkIn;
        }

        $answer = strtoupper($data['answer']);

        $checkIn = DB::transaction(function () use ($checkIn, $answer, $data, $user) {
            $checkIn->fill([
                'status' => $answer,
                'responded_at' => now(),
            ]);

            if (isset($data['latitude'], $data['longitude'])) {
                $user->forceFill([
                    'last_known_latitude' => $data['latitude'],
                    'last_known_longitude' => $data['longitude'],
                    'last_location_at' => now(),
                ])->save();
            }

            $checkIn->save();

            return $checkIn->refresh();
        });

        if ($answer === CheckIn::STATUS_NO) {
            $checkIn->forceFill(['emergency_notified_at' => now()])->save();

            NotifyEmergencyContactsJob::dispatch(
                userId: $user->id,
                reason: 'check_in_not_safe',
                checkInId: $checkIn->id,
            );
        }

        return $checkIn->refresh();
    }

    public function pendingFor(User $user): ?CheckIn
    {
        if (! $user->check_in_enabled) {
            return null;
        }

        $this->ensureTodayFor($user);

        return CheckIn::query()
            ->where('user_id', $user->id)
            ->where('status', CheckIn::STATUS_PENDING)
            ->orderByDesc('check_in_date')
            ->orderByDesc('id')
            ->first();
    }

    /** Buat check-in hari ini saat diminta jika cron belum membuatnya. */
    private function ensureTodayFor(User $user): void
    {
        if (! config('selamet.check_in.enabled', true) || ! $user->is_active) {
            return;
        }

        $tz = (string) config('selamet.check_in.timezone', 'Asia/Jakarta');
        [$hour, $minute] = array_pad(
            array_map('intval', explode(':', (string) config('selamet.check_in.time', '09:00'))),
            2,
            0
        );
        $now = now($tz);
        if ($now->lessThan($now->copy()->setTime($hour, $minute, 0))) {
            return;
        }

        $date = $now->toDateString();
        $exists = CheckIn::query()
            ->where('user_id', $user->id)
            ->whereDate('check_in_date', $date)
            ->exists();
        if ($exists) {
            return;
        }

        try {
            CheckIn::create([
                'user_id' => $user->id,
                'question' => (string) config('selamet.check_in.question'),
                'status' => CheckIn::STATUS_PENDING,
                'check_in_date' => $date,
                'sent_at' => now(),
            ]);
        } catch (\Illuminate\Database\QueryException) {
            // Sudah dibuat proses lain.
        }
    }

    /**
     * Aktif/nonaktif check-in harian per user.
     * Saat dimatikan, pending yang ada ditandai SKIPPED agar tidak di-escalate.
     */
    public function setEnabled(User $user, bool $enabled): User
    {
        $user->forceFill(['check_in_enabled' => $enabled])->save();

        if (! $enabled) {
            $cancelled = CheckIn::query()
                ->where('user_id', $user->id)
                ->where('status', CheckIn::STATUS_PENDING)
                ->update([
                    'status' => CheckIn::STATUS_SKIPPED,
                    'responded_at' => now(),
                ]);

            Log::channel('sos')->info('Check-in dinonaktifkan user', [
                'user_id' => $user->id,
                'pending_skipped' => $cancelled,
            ]);
        }

        return $user->refresh();
    }

    public function processEscalations(): array
    {
        $warningHours = max(1, (int) config('selamet.check_in.warning_after_hours', 36));
        $emergencyHours = max(1, (int) config('selamet.check_in.emergency_after_warning_hours', 6));

        $warned = 0;
        $emergencies = 0;

        // 1) Warning setelah 36 jam tanpa respons (hanya user yang masih aktifkan check-in)
        CheckIn::query()
            ->where('status', CheckIn::STATUS_PENDING)
            ->whereNull('warned_at')
            ->where('sent_at', '<=', now()->subHours($warningHours))
            ->whereHas('user', fn ($q) => $q->where('check_in_enabled', true)->where('is_active', true))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->each(function (CheckIn $checkIn) use (&$warned) {
                $checkIn->forceFill(['warned_at' => now()])->save();
                SendCheckInFcmJob::dispatch($checkIn->id, 'warning');
                $warned++;
            });

        // 2) WA kontak darurat 6 jam setelah warning masih belum balas
        CheckIn::query()
            ->where('status', CheckIn::STATUS_PENDING)
            ->whereNotNull('warned_at')
            ->whereNull('emergency_notified_at')
            ->where('warned_at', '<=', now()->subHours($emergencyHours))
            ->whereHas('user', fn ($q) => $q->where('check_in_enabled', true)->where('is_active', true))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->each(function (CheckIn $checkIn) use (&$emergencies) {
                $checkIn->forceFill(['emergency_notified_at' => now()])->save();

                NotifyEmergencyContactsJob::dispatch(
                    userId: $checkIn->user_id,
                    reason: 'check_in_no_response',
                    checkInId: $checkIn->id,
                );
                $emergencies++;
            });

        return compact('warned', 'emergencies');
    }
}
