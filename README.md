# SELAMET API — Backend Laravel

> **Untuk AI / developer:** dokumen ini adalah sumber kebenaran ringkas proyek. Baca ini dulu sebelum mengubah kode. Detail kontrak HTTP ada di `docs/API.md`; OpenAPI di `storage/api-docs/openapi.json` (UI: `/api/v1/docs`).

## 1. Apa ini

**SELAMET** adalah backend REST API untuk aplikasi Android Flutter keselamatan gempa (Indonesia).

Tujuan produk:
1. Poll data gempa resmi **BMKG** di server (klien Flutter **tidak** memanggil BMKG langsung).
2. Cocokkan lokasi user dengan gempa (Haversine + radius magnitude).
3. Kirim alert ke HP user via **FCM**.
4. Minta konfirmasi keselamatan: `AMAN` / `BUTUH_BANTUAN` / `BELUM_MERESPONS`.
5. Jika butuh bantuan / SOS / tidak merespons terlalu lama → WhatsApp ke **kontak darurat** via **Fonnte**.
6. Check-in harian wellness (YA/TIDAK) dengan eskalasi terpisah dari gempa.
7. Auth pakai **nomor HP** + **OTP WhatsApp** (bukan email).

**Disclaimer produk (wajib dihormati di copy & logika):**
- `BELUM_MERESPONS` / tidak jawab check-in **bukan bukti kecelakaan**.
- Matching lokasi adalah **estimasi kedekatan**, bukan kepastian bahaya.
- Attribution data gempa: **BMKG**.

## 2. Stack & runtime

| Item | Nilai |
|------|--------|
| Framework | Laravel **10** |
| PHP | **^8.1** |
| Auth | Laravel Sanctum (Bearer) + login/register **phone** + OTP Fonnte |
| DB | MySQL (nama DB default: `selamet`) |
| Queue | `database` (`QUEUE_CONNECTION=database`) |
| HTTP client BMKG/Fonnte/FCM | Guzzle |
| Base path API | `/api/v1` |
| Docs Swagger | `GET /api/v1/docs` |
| Spec OpenAPI | `storage/api-docs/openapi.json` (+ `GET /api/v1/docs/openapi.json`) |

## 3. Setup lokal (Laragon / artisan)

```bash
composer install
cp .env.example .env
php artisan key:generate
# Edit .env: DB_*, FONNTE_TOKEN, FCM_* sesuai kebutuhan
php artisan migrate
php artisan serve
```

**Wajib jalan bersamaan saat uji fitur notifikasi / WA:**

```bash
php artisan queue:work
php artisan schedule:work
```

Tanpa `queue:work`, response HTTP bisa `201`/`200` tapi FCM/Fonnte **belum terkirim** (job masih di tabel `jobs`).

## 4. Envelope response API

Sukses:
```json
{ "success": true, "message": "...", "data": {} }
```

Error:
```json
{ "success": false, "message": "...", "errors": {} }
```

Auth header: `Authorization: Bearer {token}`  
Validasi gagal: selalu **JSON 422** (kelas `App\Http\Requests\Api\ApiFormRequest`), bukan redirect HTML.

## 5. Peta endpoint (ringkas)

Prefix penuh: `/api/v1/...`  
Definisi route: `routes/api.php`

| Area | Method & path | Auth | Catatan |
|------|----------------|------|---------|
| Docs | `GET docs`, `GET docs/openapi.json` | Publik | |
| OTP | `POST auth/otp/send`, `POST auth/otp/verify` | Publik | throttle `otp`; WA Fonnte |
| Auth | `POST auth/register` | Publik | phone+password; kirim OTP; **belum** kasih token jika OTP wajib |
| Auth | `POST auth/login` | Publik | phone+password; tolak jika HP belum verified |
| Auth | `GET auth/me`, `POST auth/logout`, `PUT auth/password` | Sanctum + active | ganti password: current + new confirmed; token lain dicabut |
| Gempa | `GET earthquakes`, `latest`, `{id}` | Sanctum + active | Data BMKG (+ demo jika ada) |
| Lokasi | `POST locations`, `GET locations/latest` | Sanctum + active | Update `users.last_known_*` |
| Device | `POST/DELETE device-tokens` | Sanctum + active | Token FCM |
| Kontak | CRUD `emergency-contacts` | Sanctum + active | Simpan kontak bisa wajib OTP (`purpose=emergency_contact`) |
| Safety | `POST/GET safety-confirmations` | Sanctum + active | POST throttle `emergency_notify` |
| SOS | `POST sos`, `GET sos`, `GET sos/{id}` | Sanctum + active | POST throttle `sos` 5/menit |
| Check-in | `GET/PUT check-ins/settings`, `GET check-ins/pending`, `POST check-ins/{id}/respond` | Sanctum + active | respond throttle `emergency_notify`; user bisa matikan per akun |
| Komunitas | `POST communities`, roster, join-requests, `safety-board`; publik: `preview-join`, `register` | Campuran | Mode RT/desa/instansi; pantau warga saat gempa |
| Demo | `GET demo/status`, `POST demo/earthquakes` | Sanctum + active | Default **OFF**; throttle `demo` 3/menit |

Middleware `active` = `EnsureUserIsActive`: `is_active=false` atau (OTP wajib dan `phone_verified_at` null) → 403.

## 6. Alur bisnis utama (wajib dipahami AI)

### 6.0 Auth HP + OTP (urutan benar)

```
1. POST /auth/register { name, phone, password }
   → buat user (phone_verified_at = null)
   → kirim OTP WA (purpose=register)
   → response: token=null, otp_sent=true

2. User masukkan 6 digit
   POST /auth/otp/verify { phone, code, purpose=register }
   → set phone_verified_at
   → return access_token (+ data user)

3. Baru boleh panggil API terautentikasi
```

- Resend: `POST /auth/otp/send` `{ phone, purpose=register }`
- Validasi nomor: digit saja, awalan `08`/`62`, panjang 10–18 (`App\Support\PhoneNumber`)
- Kontak darurat: isi nomor → OTP `emergency_contact` → verify → `POST /emergency-contacts` + `verification_token`
- **Tidak retroaktif:** user baru **tidak** dapat notifikasi gempa yang sudah lewat; hanya event baru setelah daftar+lokasi (atau tombol demo)

### 6.0b Mode komunitas

Dua jalur di app: **Individu** (default) dan **Komunitas** (RT/desa/instansi).

1. Pengelola login → `POST /communities` (kecamatan, desa, RT) → dapat `code` mis. `INA-2026-SUKAJADI-PASTEUR-RT05`
2. Import warga: `POST /communities/{id}/roster` JSON `roster[]` atau file **CSV/TXT/Excel/PDF** (cukup kolom/daftar NIK; header opsional: `nik`, `Nomor Induk Kependudukan`, dll.)
3. Warga: `POST /communities/preview-join` `{code,nik}` lalu `POST /communities/register`
   - NIK ada di roster → registrasi + OTP/login
   - NIK belum ada → `pending_approval` (belum akun); pengelola `approve` / `reject`
4. Pantau gempa: `GET /communities/{id}/safety-board?earthquake_event_id=` → ringkasan AMAN / BUTUH_BANTUAN / BELUM_MERESPONS

Notifikasi individu & komunitas hanya untuk gempa **M ≥ 3.0** (`BMKG_ALERT_MIN_MAGNITUDE`).

### 6.1 Gempa live (multi-sumber BMKG + InaTEWS)

Sumber (independen, interval terpisah di `config/bmkg.php`):
- InaTEWS: `lastql` (deteksi awal), `datagempa` (diseminasi/tsunami), `gempaql` (riwayat)
- Open Data: `autogempa`, `gempaterkini`, `gempadirasakan`

```
schedule everyMinute
  → FetchBmkgEarthquakesJob
  → EarthquakePollService (skip sumber jika interval belum lewat)
  → SourceNormalizer → earthquake_observations (+ raw_payload)
  → EventReconciliationService (official ID → spatiotemporal + toleransi)
  → AlertDecisionEngine (no double-notify; update parameter ≠ alarm baru)
  → MatchUsersForEarthquakeJob (user dalam radius + lokasi tidak basi)
  → SafetyConfirmationService.ensurePending (BELUM_MERESPONS)
  → EarthquakeNotificationService + SendEarthquakeFcmNotificationJob
```

Monitoring internal: `GET /api/v1/monitoring/earthquake-sources`  
Disclaimer: Selamet **bukan** pengganti peringatan resmi BMKG.

File kunci:
- `app/Services/Bmkg/*`
- `app/Jobs/FetchBmkgEarthquakesJob.php`
- `app/Jobs/MatchUsersForEarthquakeJob.php`
- `app/Services/Location/LocationMatcherService.php`
- `config/bmkg.php`

### 6.2 Matching lokasi

- Hanya user `is_active`, punya lat/lon, dan `last_location_at` tidak null.
- Lokasi lebih lama dari `LOCATION_MAX_AGE_HOURS` (default **24**) → **tidak di-match**.
- Radius bergantung magnitude (`LocationMatcherService::radiusForMagnitude`).
- `match_type`: `felt_region` jika `felt` terisi; else `epicenter_proximity`.
- **Tidak pernah broadcast ke seluruh user.**

### 6.3 Safety setelah gempa

Status: `BELUM_MERESPONS` | `AMAN` | `BUTUH_BANTUAN`

- `BUTUH_BANTUAN` → `NotifyEmergencyContactsJob` (reason `need_help`) → Fonnte.
- Scheduler tiap 15 menit: `ProcessUnansweredSafetyConfirmationsJob`  
  jika masih `BELUM_MERESPONS` > `SAFETY_NO_RESPONSE_HOURS` (default 6) → WA (reason `no_response`).

### 6.4 SOS

- `POST /sos` menyimpan `sos_reports`, status awal `notifying`.
- Dispatch `NotifyEmergencyContactsJob` (reason `sos`) ke kontak dengan `notify_on_sos=true`.
- Fonnte: teks lalu pin lokasi (terpisah).
- Tanpa kontak darurat → tidak ada WA (status bisa jadi `failed`).

### 6.5 Check-in harian

Config: `config/selamet.php` → `check_in.*`

1. `CreateDailyCheckInsJob` jam `CHECK_IN_TIME` (default 08:00 Asia/Jakarta).
2. FCM prompt `YA`/`TIDAK`.
3. Jawab `TIDAK` → WA segera (`check_in_not_safe`).
4. Belum jawab `CHECK_IN_WARNING_HOURS` (36) → FCM warning.
5. Masih kosong `CHECK_IN_EMERGENCY_HOURS` (6) setelah warning → WA (`check_in_no_response`).

### 6.6 Mode demo (uji saja)

- Env: `DEMO_MODE_ENABLED` default **false**.
- Di `APP_ENV=production` **selalu off** (kode memaksa).
- `POST /demo/earthquakes` buat event `source_feed=demo` dekat user.
- Matching **hanya user pemanggil** (`MatchUsersForEarthquakeJob($eventId, $onlyUserId)`), bukan massal.
- Modes: `near_me` | `clone_latest`.
- CLI: `php artisan selamet:demo-earthquake {user_id}`

## 7. Integrasi eksternal

### BMKG
- Hanya server yang poll.
- Client: `BmkgEarthquakeClient`.
- Jangan buat event palsu jika feed gagal/kosong.

### FCM (Firebase Cloud Messaging)
- `FCM_ENABLED=false` sampai credentials siap.
- Butuh: `FCM_PROJECT_ID`, file service account di `FCM_CREDENTIALS_PATH`.
- Service: `app/Services/Notification/FcmService.php`.

### Fonnte (WhatsApp)
- Env: `FONNTE_TOKEN`.
- Service: `FonnteService`; job: `SendFonnteMessageJob`.
- Dipakai untuk: SOS / need_help / no_response / check-in / **OTP**.
- Teks WA template: `NotifyEmergencyContactsJob::buildMessage()`; OTP di `OtpService`.
- Audit: tabel `emergency_notification_logs`; OTP di `otp_codes`.

### BMKG feed URL (referensi)
- `https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json`
- `https://data.bmkg.go.id/DataMKG/TEWS/gempaterkini.json`
- `https://data.bmkg.go.id/DataMKG/TEWS/gempadirasakan.json`
- Config: `config/bmkg.php` (bukan InaTEWS — InaTEWS bukan API publik biasa)

## 8. Struktur folder penting

```
app/
  Console/Commands/     # bmkg:poll, selamet:demo-earthquake, selamet:simulate-match
  Http/Controllers/Api/ # termasuk OtpController
  Http/Requests/Api/    # semua extends ApiFormRequest
  Http/Middleware/      # EnsureUserIsActive (+ cek phone verified), Authenticate
  Jobs/                 # BMKG, match, FCM, Fonnte, check-in, safety escalation
  Models/               # termasuk OtpCode
  Services/
    Bmkg/
    Location/
    Notification/       # FCM, Fonnte, EarthquakeNotification
    Safety/
    Sos/
    CheckIn/
    Demo/
    Otp/                # OtpService
  Support/              # ApiResponse, PhoneNumber
config/
  bmkg.php
  selamet.php           # safety, check-in, demo, location_max_age, otp
  sanctum.php           # expiration token (default 30 hari)
  fonnte.php
database/migrations/
docs/
  API.md
  ARCHITECTURE.md
  DATABASE.md
  README.md
storage/api-docs/openapi.json
tests/Feature/          # + OtpTest, Auth, BMKG, Location, Safety/SOS, CheckIn, Demo
routes/api.php
```

## 9. Scheduler (app/Console/Kernel.php)

| Jadwal | Job | Fungsi |
|--------|-----|--------|
| everyMinute | `FetchBmkgEarthquakesJob` | Poll BMKG |
| everyFifteenMinutes | `ProcessUnansweredSafetyConfirmationsJob` | Eskalasi gempa no-response |
| dailyAt CHECK_IN_TIME | `CreateDailyCheckInsJob` | Check-in harian |
| everyFifteenMinutes | `ProcessCheckInEscalationsJob` | Warning + WA check-in |

Semua pakai `withoutOverlapping`.

## 10. Perintah Artisan

```bash
php artisan bmkg:poll --sync
php artisan selamet:simulate-match {event_id?} --sync
php artisan selamet:demo-earthquake {user_id} --mode=near_me --magnitude=5.0 --offset_km=15
php artisan queue:work
php artisan schedule:work
php artisan test
```

## 11. Env kritis

Lihat `.env.example`. Yang paling sering relevan:

| Key | Arti |
|-----|------|
| `QUEUE_CONNECTION=database` | WA/FCM/job butuh worker atau cron |
| `FONNTE_TOKEN` | Kirim WhatsApp + OTP |
| `FCM_ENABLED` / `FCM_*` | Push ke Android |
| `SAFETY_NO_RESPONSE_HOURS` | Default 6 |
| `LOCATION_MAX_AGE_HOURS` | Default 24; `0` = matikan filter |
| `CHECK_IN_*` | Jadwal & eskalasi check-in |
| `DEMO_MODE_ENABLED` | Default false; `true` hanya untuk tombol uji |
| `SANCTUM_TOKEN_EXPIRATION` | Menit; default 43200 (30 hari) |
| `OTP_REQUIRED_ON_REGISTER` | Default true — register → OTP → baru token |
| `OTP_REQUIRED_ON_EMERGENCY_CONTACT` | Default true |
| `OTP_LENGTH` / `OTP_EXPIRE_MINUTES` | Default 6 digit / 5 menit |
| `OTP_RESEND_COOLDOWN_SECONDS` | Default 60 |

Hosting shared: pakai **Cron Jobs** tiap menit (`schedule:run` + `queue:work --stop-when-empty`), jangan andalkan Terminal cPanel.

## 12. Keamanan & batasan (jangan dilanggar)

1. **Ownership:** kontak, SOS, check-in, safety selalu filter `user_id` = auth user.
2. **Demo** tidak boleh notify user lain; di production selalu off.
3. Endpoint yang memicu WA punya throttle (`sos`, `emergency_notify`, `otp`).
4. Register/login/OTP di-throttle.
5. Token Sanctum ber-expiry.
6. User nonaktif / HP belum OTP → tidak boleh pakai API privat.
7. Jangan log secret (token Fonnte/FCM) ke repo.
8. Jangan ubah copy WA menjadi menuduh kecelakaan hanya karena tidak merespons.
9. Demo ≠ WA. WA dari SOS / BUTUH_BANTUAN / check-in TIDAK / timeout.
10. Swagger uji WA butuh kontak darurat + cron/queue worker.

## 13. Status fitur

| Fitur | Status |
|-------|--------|
| Auth phone (tanpa email) + Sanctum | ✅ |
| OTP WhatsApp register & kontak | ✅ |
| Validasi format nomor HP | ✅ |
| Poll BMKG + dedupe + match | ✅ |
| Lokasi + filter lokasi basi | ✅ |
| FCM pipeline kode | ✅ (credentials production ⏳) |
| Safety + eskalasi 6 jam | ✅ |
| SOS + kontak darurat + Fonnte | ✅ |
| Check-in harian + eskalasi | ✅ |
| Demo gempa (aman, on-demand) | ✅ default off |
| Hardening throttle/token/active | ✅ |
| Collection Postman | ❌ opsional (pakai Swagger) |

## 14. Dokumen lanjutan

| File | Isi |
|------|-----|
| [`docs/API.md`](docs/API.md) | Kontrak endpoint + contoh JSON untuk Flutter |
| [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md) | Arsitektur & keputusan desain |
| [`docs/DATABASE.md`](docs/DATABASE.md) | Skema tabel |
| [`docs/README.md`](docs/README.md) | Indeks dokumentasi |
| Swagger | `http://127.0.0.1:8000/api/v1/docs` |

## 15. Invarian singkat untuk AI coding agent

- Ubah API → update `docs/API.md` **dan** `storage/api-docs/openapi.json` (+ README bila alur berubah).
- Job notifikasi async → uji dengan `queue:work`/cron, jangan anggap HTTP 201 = Fonnte sukses.
- Gempa live vs demo: live = match semua dalam radius; demo = hanya pemanggil + `source_feed=demo`.
- Auth: register dulu → OTP → baru `access_token` (bukan OTP sebelum form register).
- FormRequest API baru → extends `ApiFormRequest`.
- Jangan menambah broadcast gempa ke seluruh user / match retroaktif ke user baru.
- Prefer service di `app/Services/*` daripada logika gemuk di controller.
- Test feature relevan ada di `tests/Feature/*` (termasuk `OtpTest`).

---

**Nama proyek aplikasi:** SELAMET  
**Repo ini:** backend API saja (bukan kode Flutter).
