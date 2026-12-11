<?php

namespace App\Jobs;

use App\Services\CheckIn\CheckInService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessCheckInEscalationsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(CheckInService $checkInService): void
    {
        $result = $checkInService->processEscalations();

        Log::channel('sos')->info('Eskalasi check-in diproses', $result);
    }
}
