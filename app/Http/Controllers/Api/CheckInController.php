<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RespondCheckInRequest;
use App\Http\Requests\Api\UpdateCheckInSettingsRequest;
use App\Models\CheckIn;
use App\Services\CheckIn\CheckInService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class CheckInController extends Controller
{
    public function __construct(
        private readonly CheckInService $checkInService,
    ) {
    }

    public function settings(Request $request): JsonResponse
    {
        $user = $request->user();

        return ApiResponse::success([
            'enabled' => (bool) $user->check_in_enabled,
            'global_enabled' => (bool) config('selamet.check_in.enabled', true),
            'time' => (string) config('selamet.check_in.time', '08:00'),
            'timezone' => (string) config('selamet.check_in.timezone', 'Asia/Jakarta'),
            'question' => (string) config('selamet.check_in.question'),
        ]);
    }

    public function updateSettings(UpdateCheckInSettingsRequest $request): JsonResponse
    {
        $user = $this->checkInService->setEnabled(
            $request->user(),
            (bool) $request->boolean('enabled')
        );

        return ApiResponse::success([
            'enabled' => (bool) $user->check_in_enabled,
            'global_enabled' => (bool) config('selamet.check_in.enabled', true),
        ], $user->check_in_enabled
            ? 'Check-in harian diaktifkan.'
            : 'Check-in harian dinonaktifkan. Notifikasi absen harian tidak akan dikirim.');
    }

    public function pending(Request $request): JsonResponse
    {
        $checkIn = $this->checkInService->pendingFor($request->user());

        if ($checkIn === null) {
            return ApiResponse::success(null, 'Tidak ada check-in pending');
        }

        return ApiResponse::success($this->transform($checkIn));
    }

    public function respond(RespondCheckInRequest $request, int $id): JsonResponse
    {
        $checkIn = CheckIn::query()->find($id);

        if ($checkIn === null || $checkIn->user_id !== $request->user()->id) {
            return ApiResponse::error('Check-in tidak ditemukan.', 404);
        }

        $updated = $this->checkInService->respond(
            $request->user(),
            $checkIn,
            $request->validated()
        );

        return ApiResponse::success(
            $this->transform($updated),
            $updated->status === CheckIn::STATUS_NO
                ? 'Respons tersimpan. Kontak darurat sedang diberitahu.'
                : 'Check-in tersimpan. Terima kasih.'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function transform(CheckIn $checkIn): array
    {
        return [
            'id' => $checkIn->id,
            'question' => $checkIn->question,
            'status' => $checkIn->status,
            'options' => [CheckIn::STATUS_YES, CheckIn::STATUS_NO],
            'check_in_date' => optional($checkIn->check_in_date)?->toDateString(),
            'sent_at' => optional($checkIn->sent_at)?->toIso8601String(),
            'warned_at' => optional($checkIn->warned_at)?->toIso8601String(),
            'responded_at' => optional($checkIn->responded_at)?->toIso8601String(),
            'warning_after_hours' => (int) config('selamet.check_in.warning_after_hours', 36),
            'emergency_after_warning_hours' => (int) config('selamet.check_in.emergency_after_warning_hours', 6),
            'note' => 'Tidak merespons bukan bukti kecelakaan. Setelah peringatan, kontak darurat dapat diberi tahu.',
        ];
    }
}
