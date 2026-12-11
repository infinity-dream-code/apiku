<?php

namespace App\Console\Commands;

use App\Jobs\MatchUsersForEarthquakeJob;
use App\Models\EarthquakeEvent;
use Illuminate\Console\Command;

class SimulateEarthquakeMatchCommand extends Command
{
    protected $signature = 'selamet:simulate-match
                            {earthquake_id? : ID kejadian gempa; default = terbaru}
                            {--sync : Jalankan matching langsung tanpa queue}';

    protected $description = 'Simulasikan pencocokan lokasi + antrean notifikasi untuk sebuah kejadian gempa';

    public function handle(): int
    {
        $id = $this->argument('earthquake_id');

        $event = $id
            ? EarthquakeEvent::query()->find($id)
            : EarthquakeEvent::query()->orderByDesc('bmkg_datetime')->orderByDesc('id')->first();

        if ($event === null) {
            $this->error('Tidak ada data gempa. Jalankan php artisan bmkg:poll --sync terlebih dahulu.');

            return self::FAILURE;
        }

        $this->info("Matching untuk event #{$event->id} — M{$event->magnitude} — {$event->region}");

        if ($this->option('sync')) {
            MatchUsersForEarthquakeJob::dispatchSync($event->id);
            $this->info('Matching dijalankan secara sinkron.');
        } else {
            MatchUsersForEarthquakeJob::dispatch($event->id);
            $this->info('MatchUsersForEarthquakeJob masuk antrean.');
        }

        return self::SUCCESS;
    }
}
