<?php

namespace App\Jobs;

use App\Models\CheckIn;
use App\Models\CommunityMembership;
use App\Models\EmergencyContact;
use App\Models\EmergencyNotificationLog;
use App\Models\SafetyConfirmation;
use App\Models\SosReport;
use App\Models\User;
use App\Services\Location\PlaceNameService;
use App\Support\PhoneNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class NotifyEmergencyContactsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    public function __construct(
        public readonly int $userId,
        public readonly string $reason,
        public readonly ?int $sosReportId = null,
        public readonly ?int $safetyConfirmationId = null,
        public readonly ?int $checkInId = null,
    ) {
    }

    public function handle(): void
    {
        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        $sos = $this->sosReportId
            ? SosReport::query()->find($this->sosReportId)
            : null;

        $safety = $this->safetyConfirmationId
            ? SafetyConfirmation::query()->find($this->safetyConfirmationId)
            : null;

        $checkIn = $this->checkInId
            ? CheckIn::query()->find($this->checkInId)
            : null;

        if ($this->reason === 'no_response' && $safety !== null) {
            if ($safety->status !== SafetyConfirmation::STATUS_PENDING || $safety->responded_at !== null) {
                Log::channel('sos')->info('Eskalasi no_response dibatalkan; user sudah merespons', [
                    'safety_confirmation_id' => $safety->id,
                    'status' => $safety->status,
                ]);

                return;
            }
        }

        if (in_array($this->reason, ['check_in_no_response'], true) && $checkIn !== null) {
            if (! $checkIn->isPending()) {
                Log::channel('sos')->info('Eskalasi check-in dibatalkan; user sudah merespons', [
                    'check_in_id' => $checkIn->id,
                    'status' => $checkIn->status,
                ]);

                return;
            }
        }

        $recipients = $this->collectRecipients($user);

        if ($recipients === []) {
            Log::channel('sos')->warning('Tidak ada penerima WA (kontak darurat / pengelola komunitas)', [
                'user_id' => $user->id,
                'reason' => $this->reason,
            ]);

            if ($sos) {
                $sos->forceFill(['status' => SosReport::STATUS_FAILED])->save();
            }

            return;
        }

        $location = $this->buildLocation($user, $sos, $safety);

        foreach ($recipients as $recipient) {
            $message = $this->buildMessage($user, $sos, $safety, $checkIn, $recipient);

            $log = EmergencyNotificationLog::create([
                'user_id' => $user->id,
                'emergency_contact_id' => $recipient['emergency_contact_id'],
                'sos_report_id' => $sos?->id,
                'safety_confirmation_id' => $safety?->id,
                'check_in_id' => $checkIn?->id,
                'channel' => 'fonnte',
                'target_phone' => $recipient['phone'],
                'message' => $message,
                'status' => 'pending',
                'attempts' => 0,
            ]);

            SendFonnteMessageJob::dispatch($log->id, $location);
        }

        if ($sos) {
            $sos->forceFill(['status' => SosReport::STATUS_NOTIFYING])->save();
        }
    }

    /**
     * Kontak darurat + pengelola komunitas; nomor sama hanya sekali.
     *
     * @return array<int, array{
     *   phone: string,
     *   emergency_contact_id: int|null,
     *   is_emergency_contact: bool,
     *   is_community_manager: bool,
     *   community_names: array<int, string>
     * }>
     */
    private function collectRecipients(User $user): array
    {
        /** @var array<string, array{phone: string, emergency_contact_id: int|null, is_emergency_contact: bool, is_community_manager: bool, community_names: array<int, string>}> $byPhone */
        $byPhone = [];

        $contactsQuery = EmergencyContact::query()->where('user_id', $user->id);

        if ($this->reason === 'sos') {
            $contactsQuery->where('notify_on_sos', true);
        } elseif (in_array($this->reason, ['need_help', 'no_response', 'check_in_no_response', 'check_in_not_safe'], true)) {
            $contactsQuery->where('notify_on_need_help', true);
        }

        foreach ($contactsQuery->get() as $contact) {
            $key = PhoneNumber::canonical($contact->phone);
            if ($key === null) {
                continue;
            }

            $byPhone[$key] = [
                'phone' => $contact->phone,
                'emergency_contact_id' => $contact->id,
                'is_emergency_contact' => true,
                'is_community_manager' => false,
                'community_names' => [],
            ];
        }

        if ((bool) config('selamet.community.notify_managers_on_alert', true)) {
            $communityIds = CommunityMembership::query()
                ->where('user_id', $user->id)
                ->where('status', CommunityMembership::STATUS_ACTIVE)
                ->pluck('community_id');

            if ($communityIds->isNotEmpty()) {
                $managers = CommunityMembership::query()
                    ->with(['user', 'community'])
                    ->whereIn('community_id', $communityIds)
                    ->where('status', CommunityMembership::STATUS_ACTIVE)
                    ->whereIn('role', [
                        CommunityMembership::ROLE_OWNER,
                        CommunityMembership::ROLE_ADMIN,
                    ])
                    ->where('user_id', '!=', $user->id)
                    ->get();

                foreach ($managers as $membership) {
                    $manager = $membership->user;
                    if ($manager === null || ! $manager->is_active) {
                        continue;
                    }

                    $key = PhoneNumber::canonical($manager->phone);
                    if ($key === null) {
                        continue;
                    }

                    $communityLabel = $membership->community?->name
                        ?? ('Komunitas #'.$membership->community_id);

                    if (isset($byPhone[$key])) {
                        // Nomor sudah kontak darurat (= RT yang sama) → jangan dobel kirim.
                        $byPhone[$key]['is_community_manager'] = true;
                        $byPhone[$key]['community_names'][] = $communityLabel;
                        $byPhone[$key]['community_names'] = array_values(array_unique($byPhone[$key]['community_names']));
                        continue;
                    }

                    $byPhone[$key] = [
                        'phone' => $manager->phone,
                        'emergency_contact_id' => null,
                        'is_emergency_contact' => false,
                        'is_community_manager' => true,
                        'community_names' => [$communityLabel],
                    ];
                }
            }
        }

        return array_values($byPhone);
    }

    /**
     * @param  array{
     *   phone: string,
     *   emergency_contact_id: int|null,
     *   is_emergency_contact: bool,
     *   is_community_manager: bool,
     *   community_names: array<int, string>
     * }  $recipient
     */
    private function buildMessage(
        User $user,
        ?SosReport $sos,
        ?SafetyConfirmation $safety,
        ?CheckIn $checkIn,
        array $recipient
    ): string {
        $lat = $sos?->latitude ?? $safety?->latitude ?? $user->last_known_latitude;
        $lon = $sos?->longitude ?? $safety?->longitude ?? $user->last_known_longitude;
        $hasCoords = $lat !== null && $lon !== null;
        $hours = (int) config('selamet.safety_no_response_hours', 6);
        $warningHours = (int) config('selamet.check_in.warning_after_hours', 36);
        $afterWarning = (int) config('selamet.check_in.emergency_after_warning_hours', 6);

        $totalCheckInHours = $warningHours + $afterWarning;

        if ($this->reason === 'sos') {
            $lines = [
                'SELAMET — Darurat Kesehatan',
                '',
                $user->name.' menekan tombol darurat kesehatan di aplikasi.',
                'Mohon segera dihubungi.',
                '',
                'Nama: '.$user->name,
                'No. HP: '.($user->phone ?? '-'),
            ];

            if (filled($sos?->message)) {
                $lines[] = 'Pesan dari '.$user->name.': '.$sos->message;
            }
        } elseif ($this->reason === 'check_in_not_safe') {
            $lines = [
                'SELAMET — Kondisi Tidak Baik',
                '',
                $user->name.' menjawab "Tidak" saat pantau kondisi harian.',
                'Mohon segera dihubungi untuk memastikan kondisinya.',
                '',
                'Nama: '.$user->name,
                'No. HP: '.($user->phone ?? '-'),
            ];
        } elseif ($this->reason === 'check_in_no_response') {
            $lines = [
                'SELAMET — Belum Ada Kabar',
                '',
                $user->name.' belum menjawab pantau kondisi harian selama lebih dari '.$totalCheckInHours.' jam.',
                '',
                'Artinya: dia belum membuka/menjawab di aplikasi.',
                'Ini belum tentu bahaya — bisa saja HP mati, sibuk, atau belum sempat membalas.',
                'Tetap, mohon coba hubungi untuk memastikan keadaannya.',
                '',
                'Nama: '.$user->name,
                'No. HP: '.($user->phone ?? '-'),
            ];
        } elseif ($this->reason === 'no_response') {
            $lines = [
                'SELAMET — Belum Ada Kabar Setelah Gempa',
                '',
                'Ada informasi gempa di sekitar lokasi '.$user->name.'.',
                'Sudah lewat '.$hours.' jam, dia belum menekan tombol Aman atau Butuh Bantuan di aplikasi.',
                '',
                'Artinya: belum ada konfirmasi dari aplikasi.',
                'Ini belum tentu bahaya — bisa saja HP mati, sinyal lemah, atau belum sempat membalas.',
                'Tetap, mohon coba hubungi untuk memastikan keadaannya.',
                '',
                'Nama: '.$user->name,
                'No. HP: '.($user->phone ?? '-'),
            ];
        } else {
            $lines = [
                'SELAMET — Butuh Bantuan',
                '',
                $user->name.' menekan "Butuh Bantuan" setelah ada gempa.',
                'Mohon segera dihubungi.',
                '',
                'Nama: '.$user->name,
                'No. HP: '.($user->phone ?? '-'),
            ];

            if (filled($safety?->note)) {
                $lines[] = 'Catatan: '.$safety->note;
            }
        }

        if ($recipient['is_community_manager'] && $recipient['community_names'] !== []) {
            $lines[] = '';
            $lines[] = 'Anda menerima ini sebagai pengelola komunitas: '
                .implode(', ', $recipient['community_names']).'.';
            if ($recipient['is_emergency_contact']) {
                $lines[] = 'Nomor ini juga terdaftar sebagai kontak darurat warga — pesan hanya dikirim sekali.';
            }
        }

        $lines[] = '';

        if ($hasCoords) {
            $place = app(PlaceNameService::class)->resolve((float) $lat, (float) $lon);
            if ($place !== null) {
                $lines[] = 'Lokasi: '.$place;
            }
            $lines[] = 'Lokasi terakhirnya akan dikirim sebagai pin peta di pesan berikutnya.';
            $lines[] = 'Titik koordinat: '.$lat.', '.$lon;
        } else {
            $lines[] = 'Lokasi terakhir belum tersedia.';
        }

        $lines[] = '';
        $lines[] = 'Pesan ini dikirim otomatis oleh aplikasi SELAMET.';

        return implode("\n", $lines);
    }

    private function buildLocation(User $user, ?SosReport $sos, ?SafetyConfirmation $safety): ?string
    {
        $lat = $sos?->latitude ?? $safety?->latitude ?? $user->last_known_latitude;
        $lon = $sos?->longitude ?? $safety?->longitude ?? $user->last_known_longitude;

        if ($lat === null || $lon === null) {
            return null;
        }

        return $lat.','.$lon;
    }
}
