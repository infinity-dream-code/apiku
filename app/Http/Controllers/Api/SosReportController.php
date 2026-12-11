<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreSosReportRequest;
use App\Http\Resources\SosReportResource;
use App\Models\SosReport;
use App\Services\Sos\SosReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SosReportController extends Controller
{
    public function __construct(
        private readonly SosReportService $sosReportService,
    ) {
    }

    public function store(StoreSosReportRequest $request): JsonResponse
    {
        $report = $this->sosReportService->create(
            $request->user(),
            $request->validated()
        );

        return ApiResponse::success(
            new SosReportResource($report),
            'Laporan SOS diterima. Pemberitahuan kontak darurat sedang diproses.',
            201
        );
    }

    public function index(Request $request): JsonResponse
    {
        $reports = SosReport::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('reported_at')
            ->limit(50)
            ->get();

        return ApiResponse::success(SosReportResource::collection($reports));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $report = SosReport::query()
            ->with(['emergencyNotificationLogs.emergencyContact'])
            ->where('user_id', $request->user()->id)
            ->whereKey($id)
            ->first();

        if ($report === null) {
            return ApiResponse::error('Laporan SOS tidak ditemukan.', 404);
        }

        return ApiResponse::success(new SosReportResource($report));
    }
}
