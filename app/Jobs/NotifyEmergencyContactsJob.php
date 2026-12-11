<?php

namespace App\Jobs;

use App\Models\CheckIn;
use App\Models\EmergencyContact;
use App\Models\EmergencyNotificationLog;
use App\Models\SafetyConfirmation;
use App\Models\SosReport;
use App\Models\User;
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

        $contactsQuery = EmergencyContact::query()->where('user_id', $user->id);

        if ($this->reason === 'sos') {
            $contactsQuery->where('notify_on_sos', true);
        } elseif (in_array($this->reason, ['need_help', 'no_response', 'check_in_no_response', 'check_in_not_safe'], true)) {
            $contactsQuery->where('notify_on_need_help', true);
        }

        $contacts = $contactsQuery->get();

        if ($contacts->isEmpty()) {
            Log::channel('sos')->warning('Tidak ada kontak darurat untuk diberitahu', [
                'user_id' => $user->id,
                'reason' => $this->reason,
            ]);

            if ($sos) {
                $sos->forceFill(['status' => SosReport::STATUS_FAILED])->save();
            }

            return;
        }

        $message = $this->buildMessage($user, $sos, $safety, $checkIn);
        $location = $this->buildLocation($user, $sos, $safety);

        foreach ($contacts as $contact) {
            $log = EmergencyNotificationLog::create([
                'user_id' => $user->id,
                'emergency_contact_id' => $contact->id,
                'sos_report_id' => $sos?->id,
                'safety_confirmation_id' => $safety?->id,
                'check_in_id' => $checkIn?->id,
                'channel' => 'fonnte',
                'target_phone' => $contact->phone,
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

    private function buildMessage(
        User $user,
        ?SosReport $sos,
        ?SafetyConfirmation $safety,
        ?CheckIn $checkIn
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
                'SELAMET — Minta Tolong (SOS)',
                '',
                $user->name.' menekan tombol SOS di aplikasi.',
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
                'SELAMET — Tidak Aman',
                '',
                $user->name.' menjawab "Tidak" saat ditanya apakah sedang aman.',
                'Mohon segera dihubungi untuk memastikan kondisinya.',
                '',
                'Nama: '.$user->name,
                'No. HP: '.($user->phone ?? '-'),
            ];
        } elseif ($this->reason === 'check_in_no_response') {
            $lines = [
                'SELAMET — Belum Ada Kabar',
                '',
                $user->name.' belum menjawab pertanyaan harian "Apakah kamu aman?" selama lebih dari '.$totalCheckInHours.' jam.',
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

        $lines[] = '';

        if ($hasCoords) {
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
