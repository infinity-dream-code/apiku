<?php

namespace App\Console\Commands;

use App\Jobs\FetchBmkgEarthquakesJob;
use App\Services\Bmkg\EarthquakePollService;
use Illuminate\Console\Command;

class PollBmkgEarthquakesCommand extends Command
{
    protected $signature = 'bmkg:poll
                            {--feed=* : Feed spesifik (autogempa, gempaterkini, gempadirasakan)}
                            {--sync : Jalankan langsung tanpa queue}
                            {--queue : Paksa dispatch ke queue}';

    protected $description = 'Ambil data gempa dari API BMKG, validasi, deduplikasi, dan simpan ke database';

    public function handle(EarthquakePollService $pollService): int
    {
        $feeds = $this->option('feed') ?: null;

        if (is_array($feeds) && $feeds === []) {
            $feeds = null;
        }

        $useQueue = $this->option('queue') || (! $this->option('sync') && config('queue.default') !== 'sync');

        if ($useQueue && ! $this->option('sync')) {
            FetchBmkgEarthquakesJob::dispatch($feeds);
            $this->info('Job FetchBmkgEarthquakesJob masuk antrean.');

            return self::SUCCESS;
        }

        $result = $pollService->poll($feeds);

        $this->table(
            ['Metric', 'Value'],
            [
                ['Feeds OK', implode(', ', $result['feeds_ok']) ?: '-'],
                ['Feeds Failed', $result['feeds_failed'] === [] ? '-' : json_encode($result['feeds_failed'])],
                ['Created', $result['created']],
                ['Updated', $result['updated']],
                ['Unchanged', $result['unchanged']],
                ['Notify IDs', implode(', ', $result['notify_ids']) ?: '-'],
            ]
        );

        if ($result['feeds_ok'] === [] && $result['feeds_failed'] !== []) {
            $this->error('Semua feed BMKG gagal diproses. Tidak ada kejadian gempa yang dibuat dari respons gagal.');

            return self::FAILURE;
        }

        $this->info('Polling BMKG selesai.');

        return self::SUCCESS;
    }
}
