<?php

namespace App\Console\Commands;

use App\Jobs\FetchBmkgEarthquakesJob;
use App\Services\Bmkg\EarthquakePollService;
use Illuminate\Console\Command;

class PollBmkgEarthquakesCommand extends Command
{
    protected $signature = 'bmkg:poll
                            {--feed=* : Feed spesifik (lastql, datagempa, gempaql, autogempa, gempaterkini, gempadirasakan)}
                            {--sync : Jalankan langsung tanpa queue}
                            {--queue : Paksa dispatch ke queue}
                            {--force : Abaikan interval polling per sumber}';

    protected $description = 'Ambil data gempa multi-sumber BMKG/InaTEWS, normalisasi, rekonsiliasi, dan evaluasi alert';

    public function handle(EarthquakePollService $pollService): int
    {
        $feeds = $this->option('feed') ?: null;

        if (is_array($feeds) && $feeds === []) {
            $feeds = null;
        }

        $useQueue = $this->option('queue') || (! $this->option('sync') && config('queue.default') !== 'sync');

        if ($useQueue && ! $this->option('sync')) {
            FetchBmkgEarthquakesJob::dispatch($feeds, (bool) $this->option('force'));
            $this->info('Job FetchBmkgEarthquakesJob masuk antrean.');

            return self::SUCCESS;
        }

        $result = $pollService->poll($feeds, (bool) $this->option('force'));

        $this->table(
            ['Metric', 'Value'],
            [
                ['Feeds OK', implode(', ', $result['feeds_ok']) ?: '-'],
                ['Feeds Failed', $result['feeds_failed'] === [] ? '-' : json_encode($result['feeds_failed'])],
                ['Feeds Skipped', implode(', ', $result['feeds_skipped']) ?: '-'],
                ['Created', $result['created']],
                ['Updated', $result['updated']],
                ['Unchanged', $result['unchanged']],
                ['Duplicates', $result['duplicates']],
                ['Unmatched', $result['unmatched']],
                ['Notify IDs', implode(', ', $result['notify_ids']) ?: '-'],
                ['Stale Cache', $result['using_stale_cache'] ? 'yes' : 'no'],
            ]
        );

        $this->line($result['disclaimer']);

        if ($result['feeds_ok'] === [] && $result['feeds_failed'] !== []) {
            $this->error('Semua sumber gagal diproses. Data tersimpan ditandai stale — bukan berarti tidak ada gempa.');

            return self::FAILURE;
        }

        $this->info('Polling multi-sumber BMKG selesai.');

        return self::SUCCESS;
    }
}
