<?php

namespace App\Services\Community;

use App\Models\Community;
use App\Models\CommunityJoinRequest;
use App\Models\CommunityMembership;
use App\Models\CommunityRosterEntry;
use App\Models\EarthquakeEvent;
use App\Models\OtpCode;
use App\Models\SafetyConfirmation;
use App\Models\User;
use App\Services\Otp\OtpService;
use App\Support\Nik;
use App\Support\PhoneNumber;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

class CommunityService
{
    public function __construct(
        private readonly CommunityCodeGenerator $codeGenerator,
        private readonly OtpService $otpService,
    ) {
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $owner, array $data): Community
    {
        return DB::transaction(function () use ($owner, $data) {
            if ($this->ownerAlreadyHasSameLocation($owner, $data)) {
                throw new RuntimeException(
                    'Kamu sudah membuat komunitas yang sama (kecamatan, desa, dan RT).'
                );
            }

            $code = $this->codeGenerator->generate([
                'district' => $data['district'] ?? null,
                'village' => $data['village'] ?? null,
                'rt' => $data['rt'] ?? null,
            ]);

            $community = Community::create([
                'code' => $code,
                'name' => $data['name'],
                'type' => $data['type'] ?? Community::TYPE_RT,
                'province' => $data['province'] ?? null,
                'regency' => $data['regency'] ?? null,
                'district' => $data['district'] ?? null,
                'village' => $data['village'] ?? null,
                'rw' => $data['rw'] ?? null,
                'rt' => $data['rt'] ?? null,
                'address_text' => $data['address_text'] ?? null,
                'owner_user_id' => $owner->id,
                'is_active' => true,
            ]);

            CommunityMembership::create([
                'community_id' => $community->id,
                'user_id' => $owner->id,
                'role' => CommunityMembership::ROLE_OWNER,
                'nik' => $owner->nik,
                'status' => CommunityMembership::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);

            if (! empty($data['roster']) && is_array($data['roster'])) {
                $this->addRosterRows($community, $data['roster']);
            }

            return $community->fresh(['owner']);
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array{added: int, skipped: int, errors: array<int, string>}
     */
    public function addRosterRows(Community $community, array $rows): array
    {
        $added = 0;
        $skipped = 0;
        $errors = [];

        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                $skipped++;
                continue;
            }

            $nik = Nik::normalize($row['nik'] ?? null);
            if ($nik === null || strlen($nik) !== 16) {
                $errors[] = 'Baris '.($index + 1).': NIK tidak valid';
                $skipped++;
                continue;
            }

            $existing = CommunityRosterEntry::query()
                ->where('community_id', $community->id)
                ->where('nik', $nik)
                ->first();

            if ($existing !== null) {
                if ($existing->status === CommunityRosterEntry::STATUS_REMOVED) {
                    $existing->fill([
                        'name' => $row['name'] ?? $existing->name,
                        'phone' => PhoneNumber::normalize($row['phone'] ?? null) ?? $existing->phone,
                        'notes' => $row['notes'] ?? $existing->notes,
                        'status' => CommunityRosterEntry::STATUS_LISTED,
                    ])->save();
                    $added++;
                } else {
                    $skipped++;
                }
                continue;
            }

            CommunityRosterEntry::create([
                'community_id' => $community->id,
                'nik' => $nik,
                'name' => isset($row['name']) ? trim((string) $row['name']) : null,
                'phone' => PhoneNumber::normalize($row['phone'] ?? null),
                'notes' => isset($row['notes']) ? trim((string) $row['notes']) : null,
                'status' => CommunityRosterEntry::STATUS_LISTED,
            ]);
            $added++;
        }

        return compact('added', 'skipped', 'errors');
    }

    /**
     * Import roster dari CSV/TXT/Excel/PDF (NIK wajib; nama/HP opsional).
     *
     * @return array{added: int, skipped: int, errors: array<int, string>, parsed: int}
     */
    public function importRosterFile(Community $community, UploadedFile $file): array
    {
        $rows = app(CommunityRosterImportService::class)->parseFile($file);
        $result = $this->addRosterRows($community, $rows);
        $result['parsed'] = count($rows);

        return $result;
    }

    /**
     * @deprecated Gunakan importRosterFile
     *
     * @return array{added: int, skipped: int, errors: array<int, string>, parsed?: int}
     */
    public function importRosterCsv(Community $community, UploadedFile $file): array
    {
        return $this->importRosterFile($community, $file);
    }


    /**
     * Komunitas "sama" = district + village + RT (normalized) milik owner yang sama.
     */
    private function ownerAlreadyHasSameLocation(User $owner, array $data): bool
    {
        $district = $this->codeGenerator->slug((string) ($data['district'] ?? ''));
        $village = $this->codeGenerator->slug((string) ($data['village'] ?? ''));
        $rt = $this->codeGenerator->rtToken(isset($data['rt']) ? (string) $data['rt'] : null);

        return Community::query()
            ->where('owner_user_id', $owner->id)
            ->where('is_active', true)
            ->get()
            ->contains(function (Community $community) use ($district, $village, $rt) {
                $d = $this->codeGenerator->slug((string) ($community->district ?? ''));
                $v = $this->codeGenerator->slug((string) ($community->village ?? ''));
                $r = $this->codeGenerator->rtToken($community->rt !== null ? (string) $community->rt : null);

                return $d === $district && $v === $village && $r === $rt;
            });
    }

    public function findByCode(string $code): ?Community
    {
        return Community::query()
            ->where('code', strtoupper(trim($code)))
            ->where('is_active', true)
            ->first();
    }

    /**
     * @return array{community: Community, nik_listed: bool, message: string}
     */
    public function previewJoin(string $code, string $nik): array
    {
        $community = $this->findByCode($code);
        if ($community === null) {
            throw new RuntimeException('Kode komunitas tidak ditemukan.');
        }

        $nik = Nik::normalize($nik);
        $listed = CommunityRosterEntry::query()
            ->where('community_id', $community->id)
            ->where('nik', $nik)
            ->whereIn('status', [
                CommunityRosterEntry::STATUS_LISTED,
                CommunityRosterEntry::STATUS_LINKED,
            ])
            ->exists();

        return [
            'community' => $community,
            'nik_listed' => $listed,
            'message' => $listed
                ? 'NIK terdaftar di roster. Silakan lanjut registrasi.'
                : 'NIK belum ada di roster. Pendaftaran masuk antrean persetujuan pengelola.',
        ];
    }

    /**
     * Registrasi warga ke komunitas.
     * NIK di roster → akun aktif + membership.
     * NIK belum ada → join request (belum bisa login sampai disetujui).
     *
     * @param  array{name: string, phone: string, password: string, nik: string, code: string}  $data
     * @return array{status: string, user?: User, join_request?: CommunityJoinRequest, otp?: mixed, community: Community}
     */
    public function registerMember(array $data): array
    {
        $preview = $this->previewJoin($data['code'], $data['nik']);
        $community = $preview['community'];
        $nik = Nik::normalize($data['nik']);
        $phone = PhoneNumber::normalize($data['phone']);

        if (User::query()->where('phone', $phone)->exists()) {
            throw new RuntimeException('Nomor HP sudah terdaftar. Login lalu gabung komunitas dari akun yang ada.');
        }

        if (User::query()->where('nik', $nik)->exists()) {
            throw new RuntimeException('NIK sudah terhubung ke akun lain.');
        }

        if ($preview['nik_listed']) {
            return $this->registerListedMember($community, $nik, $data, $phone);
        }

        return $this->createJoinRequest($community, $nik, $data, $phone);
    }

    /**
     * User yang sudah login bergabung ke komunitas (tanpa buat akun baru).
     *
     * @return array{status: string, community: Community, join_request?: CommunityJoinRequest, message_detail?: string}
     */
    public function joinAuthenticated(User $user, string $code, string $nik): array
    {
        $preview = $this->previewJoin($code, $nik);
        $community = $preview['community'];
        $nik = Nik::normalize($nik) ?? '';

        if ($nik === '') {
            throw new RuntimeException('NIK tidak valid.');
        }

        $already = CommunityMembership::query()
            ->where('community_id', $community->id)
            ->where('user_id', $user->id)
            ->where('status', CommunityMembership::STATUS_ACTIVE)
            ->exists();

        if ($already) {
            throw new RuntimeException('Anda sudah tergabung di komunitas ini.');
        }

        if (filled($user->nik) && $user->nik !== $nik) {
            throw new RuntimeException('NIK tidak cocok dengan akun Anda.');
        }

        $nikUsed = User::query()
            ->where('nik', $nik)
            ->where('id', '!=', $user->id)
            ->exists();
        if ($nikUsed) {
            throw new RuntimeException('NIK sudah terhubung ke akun lain.');
        }

        if ($preview['nik_listed']) {
            DB::transaction(function () use ($community, $user, $nik) {
                if (! filled($user->nik)) {
                    $user->forceFill(['nik' => $nik])->save();
                }

                CommunityMembership::create([
                    'community_id' => $community->id,
                    'user_id' => $user->id,
                    'role' => CommunityMembership::ROLE_MEMBER,
                    'nik' => $nik,
                    'status' => CommunityMembership::STATUS_ACTIVE,
                    'joined_at' => now(),
                ]);

                CommunityRosterEntry::query()
                    ->where('community_id', $community->id)
                    ->where('nik', $nik)
                    ->update([
                        'status' => CommunityRosterEntry::STATUS_LINKED,
                        'user_id' => $user->id,
                        'name' => $user->name,
                        'phone' => $user->phone,
                    ]);
            });

            return [
                'status' => 'joined',
                'community' => $community,
                'message_detail' => 'Berhasil bergabung ke komunitas.',
            ];
        }

        $pending = CommunityJoinRequest::query()
            ->where('community_id', $community->id)
            ->where(function ($q) use ($nik, $user) {
                $q->where('nik', $nik)->orWhere('user_id', $user->id);
            })
            ->where('status', CommunityJoinRequest::STATUS_PENDING)
            ->exists();

        if ($pending) {
            throw new RuntimeException('Pengajuan bergabung Anda sudah ada dan menunggu persetujuan.');
        }

        $request = CommunityJoinRequest::create([
            'community_id' => $community->id,
            'nik' => $nik,
            'name' => $user->name,
            'phone' => $user->phone,
            'password' => Hash::make(Str::random(32)),
            'status' => CommunityJoinRequest::STATUS_PENDING,
            'user_id' => $user->id,
        ]);

        return [
            'status' => 'pending_approval',
            'community' => $community,
            'join_request' => $request,
            'message_detail' => 'Pengajuan dikirim. Menunggu persetujuan pengelola komunitas.',
        ];
    }

    private function registerListedMember(
        Community $community,
        string $nik,
        array $data,
        string $phone
    ): array {
        $otpRequired = (bool) config('selamet.otp.required_on_register', true);

        $result = DB::transaction(function () use ($community, $nik, $data, $phone, $otpRequired) {
            $user = User::create([
                'name' => $data['name'],
                'phone' => $phone,
                'nik' => $nik,
                'password' => $data['password'],
                'phone_verified_at' => $otpRequired ? null : now(),
                'is_active' => true,
            ]);

            CommunityMembership::create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'role' => CommunityMembership::ROLE_MEMBER,
                'nik' => $nik,
                'status' => CommunityMembership::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);

            CommunityRosterEntry::query()
                ->where('community_id', $community->id)
                ->where('nik', $nik)
                ->update([
                    'status' => CommunityRosterEntry::STATUS_LINKED,
                    'user_id' => $user->id,
                    'name' => $data['name'],
                    'phone' => $phone,
                ]);

            return $user;
        });

        $otp = null;
        if ($otpRequired) {
            try {
                $otp = $this->otpService->send($phone, OtpCode::PURPOSE_REGISTER);
            } catch (RuntimeException $e) {
                Log::warning('OTP komunitas gagal dikirim', ['phone' => $phone, 'error' => $e->getMessage()]);
            }
        }

        return [
            'status' => 'registered',
            'user' => $result->fresh(),
            'community' => $community,
            'otp' => $otp,
            'otp_required' => $otpRequired,
            'otp_sent' => $otp !== null,
        ];
    }

    /**
     * @param  array{name: string, password: string}  $data
     * @return array{status: string, join_request: CommunityJoinRequest, community: Community}
     */
    private function createJoinRequest(
        Community $community,
        string $nik,
        array $data,
        string $phone
    ): array {
        $pending = CommunityJoinRequest::query()
            ->where('community_id', $community->id)
            ->where('nik', $nik)
            ->where('status', CommunityJoinRequest::STATUS_PENDING)
            ->exists();

        if ($pending) {
            throw new RuntimeException('Sudah ada pengajuan bergabung untuk NIK ini yang menunggu persetujuan.');
        }

        if (CommunityJoinRequest::query()
            ->where('phone', $phone)
            ->where('status', CommunityJoinRequest::STATUS_PENDING)
            ->exists()) {
            throw new RuntimeException('Nomor HP ini sudah ada di antrean persetujuan.');
        }

        $request = CommunityJoinRequest::create([
            'community_id' => $community->id,
            'nik' => $nik,
            'name' => $data['name'],
            'phone' => $phone,
            'password' => Hash::make($data['password']),
            'status' => CommunityJoinRequest::STATUS_PENDING,
        ]);

        return [
            'status' => 'pending_approval',
            'join_request' => $request,
            'community' => $community,
        ];
    }

    public function approveJoinRequest(Community $community, CommunityJoinRequest $request, User $reviewer): User
    {
        if ($request->community_id !== $community->id) {
            throw new RuntimeException('Pengajuan tidak termasuk komunitas ini.');
        }

        if ($request->status !== CommunityJoinRequest::STATUS_PENDING) {
            throw new RuntimeException('Pengajuan sudah diproses.');
        }

        $otpRequired = (bool) config('selamet.otp.required_on_register', true);
        $fromExistingAccount = filled($request->user_id);

        $user = DB::transaction(function () use ($community, $request, $reviewer, $otpRequired) {
            // Pengajuan dari akun yang sudah login.
            if ($request->user_id) {
                $user = User::query()->find($request->user_id);
                if ($user === null) {
                    throw new RuntimeException('Akun pemohon tidak ditemukan.');
                }

                if (! filled($user->nik)) {
                    $user->forceFill(['nik' => $request->nik])->save();
                }

                CommunityMembership::create([
                    'community_id' => $community->id,
                    'user_id' => $user->id,
                    'role' => CommunityMembership::ROLE_MEMBER,
                    'nik' => $request->nik,
                    'status' => CommunityMembership::STATUS_ACTIVE,
                    'joined_at' => now(),
                ]);

                CommunityRosterEntry::query()->updateOrCreate(
                    [
                        'community_id' => $community->id,
                        'nik' => $request->nik,
                    ],
                    [
                        'name' => $user->name,
                        'phone' => $user->phone,
                        'status' => CommunityRosterEntry::STATUS_LINKED,
                        'user_id' => $user->id,
                    ]
                );

                $request->forceFill([
                    'status' => CommunityJoinRequest::STATUS_APPROVED,
                    'reviewed_by' => $reviewer->id,
                    'reviewed_at' => now(),
                ])->save();

                return $user;
            }

            if (User::query()->where('phone', $request->phone)->exists()) {
                throw new RuntimeException('Nomor HP sudah terdaftar. Tolak atau hubungi warga.');
            }

            $user = new User([
                'name' => $request->name,
                'phone' => $request->phone,
                'nik' => $request->nik,
                'phone_verified_at' => $otpRequired ? null : now(),
                'is_active' => true,
            ]);
            // Password di join request sudah di-hash; jangan hash ulang.
            $user->mergeCasts(['password' => 'string']);
            $user->password = $request->getRawOriginal('password');
            $user->save();

            CommunityMembership::create([
                'community_id' => $community->id,
                'user_id' => $user->id,
                'role' => CommunityMembership::ROLE_MEMBER,
                'nik' => $request->nik,
                'status' => CommunityMembership::STATUS_ACTIVE,
                'joined_at' => now(),
            ]);

            CommunityRosterEntry::query()->updateOrCreate(
                [
                    'community_id' => $community->id,
                    'nik' => $request->nik,
                ],
                [
                    'name' => $request->name,
                    'phone' => $request->phone,
                    'status' => CommunityRosterEntry::STATUS_LINKED,
                    'user_id' => $user->id,
                ]
            );

            $request->forceFill([
                'status' => CommunityJoinRequest::STATUS_APPROVED,
                'user_id' => $user->id,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ])->save();

            return $user;
        });

        if ($otpRequired && ! $fromExistingAccount) {
            try {
                $this->otpService->send($user->phone, OtpCode::PURPOSE_REGISTER);
            } catch (RuntimeException $e) {
                Log::warning('OTP setelah approve komunitas gagal', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $user;
    }

    public function rejectJoinRequest(
        Community $community,
        CommunityJoinRequest $request,
        User $reviewer,
        ?string $reason = null
    ): CommunityJoinRequest {
        if ($request->community_id !== $community->id) {
            throw new RuntimeException('Pengajuan tidak termasuk komunitas ini.');
        }

        if ($request->status !== CommunityJoinRequest::STATUS_PENDING) {
            throw new RuntimeException('Pengajuan sudah diproses.');
        }

        $request->forceFill([
            'status' => CommunityJoinRequest::STATUS_REJECTED,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'rejection_reason' => $reason,
        ])->save();

        return $request->refresh();
    }

    public function assertManager(User $user, Community $community): CommunityMembership
    {
        $membership = CommunityMembership::query()
            ->where('community_id', $community->id)
            ->where('user_id', $user->id)
            ->where('status', CommunityMembership::STATUS_ACTIVE)
            ->first();

        if ($membership === null || ! $membership->isManager()) {
            throw new RuntimeException('Hanya pengelola komunitas yang dapat melakukan aksi ini.');
        }

        return $membership;
    }

    /**
     * Papan pantauan warga saat gempa (atau status terakhir).
     *
     * @return array{community: Community, earthquake: ?EarthquakeEvent, summary: array<string, int>, members: array<int, array<string, mixed>>}
     */
    public function safetyBoard(Community $community, ?int $earthquakeEventId = null): array
    {
        $earthquake = null;
        if ($earthquakeEventId) {
            $earthquake = EarthquakeEvent::query()->find($earthquakeEventId);
        } else {
            $earthquake = EarthquakeEvent::query()->orderByDesc('bmkg_datetime')->orderByDesc('id')->first();
        }

        $memberships = CommunityMembership::query()
            ->with('user')
            ->where('community_id', $community->id)
            ->where('status', CommunityMembership::STATUS_ACTIVE)
            ->orderBy('id')
            ->get();

        $summary = [
            'total' => 0,
            'aman' => 0,
            'butuh_bantuan' => 0,
            'belum_merespons' => 0,
            'tidak_ada_data' => 0,
        ];

        $members = [];

        foreach ($memberships as $membership) {
            /** @var User|null $user */
            $user = $membership->user;
            if ($user === null) {
                continue;
            }

            $summary['total']++;

            $safety = null;
            if ($earthquake !== null) {
                $safety = SafetyConfirmation::query()
                    ->where('user_id', $user->id)
                    ->where('earthquake_event_id', $earthquake->id)
                    ->first();
            }

            $status = $safety?->status ?? 'TIDAK_ADA_DATA';
            match ($status) {
                SafetyConfirmation::STATUS_SAFE => $summary['aman']++,
                SafetyConfirmation::STATUS_NEED_HELP => $summary['butuh_bantuan']++,
                SafetyConfirmation::STATUS_PENDING => $summary['belum_merespons']++,
                default => $summary['tidak_ada_data']++,
            };

            $members[] = [
                'user_id' => $user->id,
                'name' => $user->name,
                'nik' => $membership->nik ?? $user->nik,
                'phone' => $user->phone,
                'role' => $membership->role,
                'safety_status' => $status,
                'safety_responded_at' => optional($safety?->responded_at)?->toIso8601String(),
                'latitude' => $safety?->latitude ?? $user->last_known_latitude,
                'longitude' => $safety?->longitude ?? $user->last_known_longitude,
                'last_location_at' => optional($user->last_location_at)?->toIso8601String(),
                'needs_help' => $status === SafetyConfirmation::STATUS_NEED_HELP,
            ];
        }

        usort($members, function (array $a, array $b) {
            $prio = [
                SafetyConfirmation::STATUS_NEED_HELP => 0,
                SafetyConfirmation::STATUS_PENDING => 1,
                'TIDAK_ADA_DATA' => 2,
                SafetyConfirmation::STATUS_SAFE => 3,
            ];

            return ($prio[$a['safety_status']] ?? 9) <=> ($prio[$b['safety_status']] ?? 9);
        });

        return [
            'community' => $community,
            'earthquake' => $earthquake,
            'summary' => $summary,
            'members' => $members,
            'note' => 'BELUM_MERESPONS / TIDAK_ADA_DATA bukan bukti kecelakaan. Selamet bukan pengganti peringatan resmi BMKG.',
        ];
    }
}
