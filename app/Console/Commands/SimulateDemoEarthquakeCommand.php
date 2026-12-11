<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Demo\DemoEarthquakeService;
use Illuminate\Console\Command;

class SimulateDemoEarthquakeCommand extends Command
{
    protected $signature = 'selamet:demo-earthquake
                            {user_id : ID user target}
                            {--mode=near_me : near_me|clone_latest}
                            {--magnitude=5.0}
                            {--offset_km=15}';

    protected $description = 'Buat gempa demo dekat lokasi user untuk pengujian tanpa ke lokasi gempa sungguhan';

    public function handle(DemoEarthquakeService $demoEarthquakeService): int
    {
        $user = User::query()->find($this->argument('user_id'));

        if ($user === null) {
            $this->error('User tidak ditemukan.');

            return self::FAILURE;
        }

        try {
            $result = $demoEarthquakeService->simulateNearUser($user, [
                'mode' => $this->option('mode'),
                'magnitude' => $this->option('magnitude'),
                'offset_km' => $this->option('offset_km'),
                'sync' => true,
            ]);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $event = $result['event'];
        $this->info("Demo gempa #{$event->id} dibuat (mode={$result['mode']}).");
        $this->line("M{$event->magnitude} — {$event->region}");
        $this->line("Koordinat: {$event->latitude}, {$event->longitude}");

        return self::SUCCESS;
    }
}
