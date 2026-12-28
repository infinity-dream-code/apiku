<?php

namespace App\Console;

use App\Jobs\CreateDailyCheckInsJob;
use App\Jobs\FetchBmkgEarthquakesJob;
use App\Jobs\ProcessCheckInEscalationsJob;
use App\Jobs\ProcessUnansweredSafetyConfirmationsJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     */
    protected function schedule(Schedule $schedule): void
    {
        // Scheduler tiap menit; interval aktual per sumber di config bmkg.sources.*.poll_interval_seconds.
        // withoutOverlapping mencegah poll bertumpuk jika job sebelumnya masih berjalan.
        $schedule->job(new FetchBmkgEarthquakesJob)
            ->everyMinute()
            ->withoutOverlapping(5)
            ->name('bmkg-poll-earthquakes');

        // Eskalasi BELUM_MERESPONS > N jam → WA kontak darurat (bukan bukti kecelakaan).
        $schedule->job(new ProcessUnansweredSafetyConfirmationsJob)
            ->everyFifteenMinutes()
            ->withoutOverlapping(10)
            ->name('safety-no-response-escalation');

        // Check-in harian: jalan tiap menit SETELAH jam target (catch-up).
        // dailyAt() hanya jalan jika cron tepat di menit itu — kalau terlewat, seharian tidak ada.
        $checkInTime = (string) config('selamet.check_in.time', '09:00');
        $checkInTz = (string) config('selamet.check_in.timezone', 'Asia/Jakarta');

        $schedule->job(new CreateDailyCheckInsJob)
            ->everyMinute()
            ->timezone($checkInTz)
            ->when(function () use ($checkInTime, $checkInTz) {
                if (! config('selamet.check_in.enabled', true)) {
                    return false;
                }

                $now = now($checkInTz);
                [$hour, $minute] = array_pad(
                    array_map('intval', explode(':', $checkInTime)),
                    2,
                    0
                );

                return $now->greaterThanOrEqualTo(
                    $now->copy()->setTime($hour, $minute, 0)
                );
            })
            ->withoutOverlapping(10)
            ->name('daily-check-ins');

        $schedule->job(new ProcessCheckInEscalationsJob)
            ->everyFifteenMinutes()
            ->when(fn () => (bool) config('selamet.check_in.enabled', true))
            ->withoutOverlapping(10)
            ->name('check-in-escalations');
    }

    /**
     * Register the commands for the application.
     */
    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
