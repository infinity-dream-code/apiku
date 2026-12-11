<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreSafetyConfirmationRequest;
use App\Services\Safety\SafetyConfirmationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SafetyConfirmationController extends Controller
{
    public function __construct(
        private readonly SafetyConfirmationService $safetyConfirmationService,
    ) {
    }

    public function store(StoreSafetyConfirmationRequest $request): JsonResponse
    {
        $confirmation = $this->safetyConfirmationService->respond(
            $request->user(),
            $request->validated()
        );

        return ApiResponse::success([
            'id' => $confirmation->id,
            'earthquake_event_id' => $confirmation->earthquake_event_id,
            'status' => $confirmation->status,
            'responded_at' => optional($confirmation->responded_at)?->toIso8601String(),
            'emergency_notified_at' => optional($confirmation->emergency_notified_at)?->toIso8601String(),
        ], 'Konfirmasi keselamatan tersimpan');
    }

    public function show(Request $request): JsonResponse
    {
        $request->validate([
            'earthquake_event_id' => ['required', 'integer', 'exists:earthquake_events,id'],
        ]);

        $data = $this->safetyConfirmationService->statusFor(
            $request->user(),
            (int) $request->query('earthquake_event_id')
        );

        return ApiResponse::success($data);
    }
}
