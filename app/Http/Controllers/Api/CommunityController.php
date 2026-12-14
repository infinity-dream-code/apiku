<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CommunityPreviewJoinRequest;
use App\Http\Requests\Api\CreateCommunityRequest;
use App\Http\Requests\Api\ImportCommunityRosterRequest;
use App\Http\Requests\Api\JoinCommunityRequest;
use App\Http\Requests\Api\RegisterCommunityMemberRequest;
use App\Http\Requests\Api\RejectCommunityJoinRequest;
use App\Http\Resources\CommunityResource;
use App\Http\Resources\UserResource;
use App\Models\Community;
use App\Models\CommunityJoinRequest;
use App\Models\CommunityMembership;
use App\Models\CommunityRosterEntry;
use App\Services\Community\CommunityService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class CommunityController extends Controller
{
    public function __construct(
        private readonly CommunityService $communityService,
    ) {
    }

    public function store(CreateCommunityRequest $request): JsonResponse
    {
        try {
            $community = $this->communityService->create(
                $request->user(),
                $request->validated()
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::success([
            'community' => new CommunityResource($community),
            'hint' => 'Bagikan kode komunitas kepada warga untuk bergabung.',
        ], 'Komunitas dibuat.', 201);
    }

    public function mine(Request $request): JsonResponse
    {
        $memberships = CommunityMembership::query()
            ->with('community')
            ->where('user_id', $request->user()->id)
            ->where('status', CommunityMembership::STATUS_ACTIVE)
            ->orderByDesc('id')
            ->get();

        $items = $memberships->map(fn (CommunityMembership $m) => [
            'role' => $m->role,
            'nik' => $m->nik,
            'joined_at' => optional($m->joined_at)?->toIso8601String(),
            'community' => new CommunityResource($m->community),
        ]);

        return ApiResponse::success(['items' => $items]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $community = Community::query()->find($id);
        if ($community === null) {
            return ApiResponse::error('Komunitas tidak ditemukan.', 404);
        }

        try {
            $this->communityService->assertManager($request->user(), $community);
        } catch (RuntimeException $e) {
            $isMember = CommunityMembership::query()
                ->where('community_id', $community->id)
                ->where('user_id', $request->user()->id)
                ->where('status', CommunityMembership::STATUS_ACTIVE)
                ->exists();

            if (! $isMember) {
                return ApiResponse::error($e->getMessage(), 403);
            }
        }

        return ApiResponse::success(new CommunityResource($community));
    }

    public function importRoster(ImportCommunityRosterRequest $request, int $id): JsonResponse
    {
        $community = Community::query()->find($id);
        if ($community === null) {
            return ApiResponse::error('Komunitas tidak ditemukan.', 404);
        }

        try {
            $this->communityService->assertManager($request->user(), $community);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 403);
        }

        try {
            if ($request->hasFile('file')) {
                $result = $this->communityService->importRosterFile($community, $request->file('file'));
            } else {
                $result = $this->communityService->addRosterRows($community, $request->input('roster', []));
                $result['parsed'] = count($request->input('roster', []));
            }
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::success($result, 'Roster warga diperbarui.');
    }

    public function roster(Request $request, int $id): JsonResponse
    {
        $community = Community::query()->find($id);
        if ($community === null) {
            return ApiResponse::error('Komunitas tidak ditemukan.', 404);
        }

        try {
            $this->communityService->assertManager($request->user(), $community);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 403);
        }

        $items = CommunityRosterEntry::query()
            ->where('community_id', $community->id)
            ->where('status', '!=', CommunityRosterEntry::STATUS_REMOVED)
            ->orderBy('name')
            ->orderBy('nik')
            ->get()
            ->map(fn (CommunityRosterEntry $e) => [
                'id' => $e->id,
                'nik' => $e->nik,
                'name' => $e->name,
                'phone' => $e->phone,
                'status' => $e->status,
                'user_id' => $e->user_id,
                'notes' => $e->notes,
            ]);

        return ApiResponse::success(['items' => $items]);
    }

    public function previewJoin(CommunityPreviewJoinRequest $request): JsonResponse
    {
        try {
            $preview = $this->communityService->previewJoin(
                $request->string('code')->toString(),
                $request->string('nik')->toString()
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 404);
        }

        return ApiResponse::success([
            'nik_listed' => $preview['nik_listed'],
            'message' => $preview['message'],
            'community' => new CommunityResource($preview['community']),
        ]);
    }

    public function registerMember(RegisterCommunityMemberRequest $request): JsonResponse
    {
        try {
            $result = $this->communityService->registerMember($request->validated());
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        if ($result['status'] === 'pending_approval') {
            return ApiResponse::success([
                'status' => 'pending_approval',
                'join_request_id' => $result['join_request']->id,
                'community' => new CommunityResource($result['community']),
                'token' => null,
                'message_detail' => 'Menunggu persetujuan pengelola komunitas. Belum bisa login sampai disetujui.',
            ], 'Pengajuan bergabung dikirim.', 202);
        }

        $user = $result['user'];
        $token = null;
        if (! ($result['otp_required'] ?? true)) {
            $token = $user->createToken('mobile')->plainTextToken;
        }

        return ApiResponse::success([
            'status' => 'registered',
            'user' => new UserResource($user),
            'community' => new CommunityResource($result['community']),
            'token' => $token,
            'otp_required' => $result['otp_required'] ?? true,
            'otp_sent' => $result['otp_sent'] ?? false,
            'otp' => $result['otp'] ?? null,
        ], 'Registrasi komunitas berhasil. Verifikasi OTP jika diminta.', 201);
    }


    public function join(JoinCommunityRequest $request): JsonResponse
    {
        try {
            $result = $this->communityService->joinAuthenticated(
                $request->user(),
                $request->string('code')->toString(),
                $request->string('nik')->toString()
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        if ($result['status'] === 'pending_approval') {
            return ApiResponse::success([
                'status' => 'pending_approval',
                'join_request_id' => $result['join_request']->id,
                'community' => new CommunityResource($result['community']),
                'message_detail' => $result['message_detail'] ?? 'Menunggu persetujuan pengelola komunitas.',
            ], 'Pengajuan bergabung dikirim.', 202);
        }

        return ApiResponse::success([
            'status' => 'joined',
            'community' => new CommunityResource($result['community']),
            'message_detail' => $result['message_detail'] ?? 'Berhasil bergabung ke komunitas.',
        ], 'Berhasil bergabung ke komunitas.');
    }
    public function joinRequests(Request $request, int $id): JsonResponse
    {
        $community = Community::query()->find($id);
        if ($community === null) {
            return ApiResponse::error('Komunitas tidak ditemukan.', 404);
        }

        try {
            $this->communityService->assertManager($request->user(), $community);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 403);
        }

        $items = CommunityJoinRequest::query()
            ->where('community_id', $community->id)
            ->where('status', CommunityJoinRequest::STATUS_PENDING)
            ->orderBy('id')
            ->get()
            ->map(fn (CommunityJoinRequest $r) => [
                'id' => $r->id,
                'nik' => $r->nik,
                'name' => $r->name,
                'phone' => $r->phone,
                'status' => $r->status,
                'created_at' => optional($r->created_at)?->toIso8601String(),
            ]);

        return ApiResponse::success(['items' => $items]);
    }

    public function approveJoin(Request $request, int $id, int $requestId): JsonResponse
    {
        $community = Community::query()->find($id);
        $joinRequest = CommunityJoinRequest::query()->find($requestId);

        if ($community === null || $joinRequest === null) {
            return ApiResponse::error('Data tidak ditemukan.', 404);
        }

        try {
            $this->communityService->assertManager($request->user(), $community);
            $user = $this->communityService->approveJoinRequest($community, $joinRequest, $request->user());
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::success([
            'user' => new UserResource($user),
            'join_request_id' => $joinRequest->id,
        ], 'Pengajuan disetujui. Warga dapat verifikasi OTP lalu login.');
    }

    public function rejectJoin(RejectCommunityJoinRequest $request, int $id, int $requestId): JsonResponse
    {
        $community = Community::query()->find($id);
        $joinRequest = CommunityJoinRequest::query()->find($requestId);

        if ($community === null || $joinRequest === null) {
            return ApiResponse::error('Data tidak ditemukan.', 404);
        }

        try {
            $this->communityService->assertManager($request->user(), $community);
            $updated = $this->communityService->rejectJoinRequest(
                $community,
                $joinRequest,
                $request->user(),
                $request->input('reason')
            );
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }

        return ApiResponse::success([
            'id' => $updated->id,
            'status' => $updated->status,
            'rejection_reason' => $updated->rejection_reason,
        ], 'Pengajuan ditolak.');
    }

    public function safetyBoard(Request $request, int $id): JsonResponse
    {
        $community = Community::query()->find($id);
        if ($community === null) {
            return ApiResponse::error('Komunitas tidak ditemukan.', 404);
        }

        try {
            $this->communityService->assertManager($request->user(), $community);
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 403);
        }

        $earthquakeId = $request->query('earthquake_event_id');
        $board = $this->communityService->safetyBoard(
            $community,
            $earthquakeId !== null && $earthquakeId !== '' ? (int) $earthquakeId : null
        );

        return ApiResponse::success([
            'community' => new CommunityResource($board['community']),
            'earthquake' => $board['earthquake'] === null ? null : [
                'id' => $board['earthquake']->id,
                'datetime' => optional($board['earthquake']->bmkg_datetime)?->toIso8601String(),
                'magnitude' => $board['earthquake']->magnitude,
                'region' => $board['earthquake']->region,
            ],
            'summary' => $board['summary'],
            'members' => $board['members'],
            'note' => $board['note'],
        ]);
    }
}
