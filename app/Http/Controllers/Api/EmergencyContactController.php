<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreEmergencyContactRequest;
use App\Http\Requests\Api\UpdateEmergencyContactRequest;
use App\Http\Resources\EmergencyContactResource;
use App\Models\EmergencyContact;
use App\Models\OtpCode;
use App\Services\Otp\OtpService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmergencyContactController extends Controller
{
    public function __construct(
        private readonly OtpService $otpService,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $contacts = EmergencyContact::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('is_primary')
            ->orderBy('name')
            ->get();

        return ApiResponse::success(EmergencyContactResource::collection($contacts));
    }

    public function store(StoreEmergencyContactRequest $request): JsonResponse
    {
        $phone = $request->string('phone')->toString();

        if ((bool) config('selamet.otp.required_on_emergency_contact', true)) {
            $ok = $this->otpService->consumeVerificationToken(
                $phone,
                OtpCode::PURPOSE_EMERGENCY_CONTACT,
                $request->input('verification_token'),
            );

            if (! $ok) {
                return ApiResponse::error(
                    'Token OTP kontak tidak valid atau kadaluarsa. Verifikasi OTP nomor kontak dulu.',
                    422
                );
            }
        }

        $contact = EmergencyContact::create([
            'user_id' => $request->user()->id,
            'name' => $request->string('name')->toString(),
            'phone' => $phone,
            'relationship' => $request->input('relationship'),
            'is_primary' => $request->boolean('is_primary'),
            'notify_on_sos' => $request->boolean('notify_on_sos', true),
            'notify_on_need_help' => $request->boolean('notify_on_need_help', true),
        ]);

        if ($contact->is_primary) {
            $this->clearOtherPrimary($request->user()->id, $contact->id);
        }

        return ApiResponse::success(new EmergencyContactResource($contact), 'Kontak darurat ditambahkan', 201);
    }

    public function update(UpdateEmergencyContactRequest $request, int $id): JsonResponse
    {
        $contact = EmergencyContact::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($id)
            ->first();

        if ($contact === null) {
            return ApiResponse::error('Kontak darurat tidak ditemukan.', 404);
        }

        $contact->fill($request->validated());

        if ($request->has('is_primary')) {
            $contact->is_primary = $request->boolean('is_primary');
        }
        if ($request->has('notify_on_sos')) {
            $contact->notify_on_sos = $request->boolean('notify_on_sos');
        }
        if ($request->has('notify_on_need_help')) {
            $contact->notify_on_need_help = $request->boolean('notify_on_need_help');
        }

        $contact->save();

        if ($contact->is_primary) {
            $this->clearOtherPrimary($request->user()->id, $contact->id);
        }

        return ApiResponse::success(new EmergencyContactResource($contact), 'Kontak darurat diperbarui');
    }

    public function destroy(Request $request, int $id): JsonResponse
    {
        $contact = EmergencyContact::query()
            ->where('user_id', $request->user()->id)
            ->whereKey($id)
            ->first();

        if ($contact === null) {
            return ApiResponse::error('Kontak darurat tidak ditemukan.', 404);
        }

        $contact->delete();

        return ApiResponse::success(null, 'Kontak darurat dihapus');
    }

    private function clearOtherPrimary(int $userId, int $keepId): void
    {
        EmergencyContact::query()
            ->where('user_id', $userId)
            ->where('id', '!=', $keepId)
            ->update(['is_primary' => false]);
    }
}
