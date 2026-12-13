<?php

namespace App\Jobs;

use App\Services\Bmkg\EarthquakePollService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class FetchBmkgEarthquakesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    /**
     * @param  array<int, string>|null  $feeds
     */
    public function __construct(
        public readonly ?array $feeds = null,
        public readonly bool $force = false,
    ) {
    }

    public function handle(EarthquakePollService $pollService): void
    {
        $result = $pollService->poll($this->feeds, $this->force);

        Log::channel('bmkg')->info('FetchBmkgEarthquakesJob selesai', $result);

        foreach ($result['notify_ids'] as $eventId) {
            MatchUsersForEarthquakeJob::dispatch((int) $eventId);
        }
    }
}
