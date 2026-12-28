<?php

namespace App\Jobs;

use App\Services\CheckIn\CheckInService;
use Illuminate\Bus\Queueable;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class CreateDailyCheckInsJob
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(CheckInService $checkInService): void
    {
        $checkInService->createDailyForActiveUsers();
    }
}
