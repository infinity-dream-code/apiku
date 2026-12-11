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

**Disclaimer produk (wajib dihormati di copy & logika):**
- `BELUM_MERESPONS` / tidak jawab check-in **bukan bukti kecelakaan**.
- Matching lokasi adalah **estimasi kedekatan**, bukan kepastian bahaya.
- Attribution data gempa: **BMKG**.

## 2. Stack & runtime

| Item | Nilai |
|------|--------|
| Framework | Laravel **10** |
| PHP | **^8.1** |
| Auth | Laravel Sanctum (Bearer token) |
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
| Auth | `POST auth/register` | Publik | throttle `register` 5/menit/IP |
| Auth | `POST auth/login` | Publik | throttle `login` 5/menit |
| Auth | `GET auth/me`, `POST auth/logout` | Sanctum + active | |
| Gempa | `GET earthquakes`, `latest`, `{id}` | Sanctum + active | Data BMKG (+ demo jika ada) |
| Lokasi | `POST locations`, `GET locations/latest` | Sanctum + active | Update `users.last_known_*` |
| Device | `POST/DELETE device-tokens` | Sanctum + active | Token FCM |
| Kontak | CRUD `emergency-contacts` | Sanctum + active | Ownership `user_id` |
| Safety | `POST/GET safety-confirmations` | Sanctum + active | POST throttle `emergency_notify` |
| SOS | `POST sos`, `GET sos`, `GET sos/{id}` | Sanctum + active | POST throttle `sos` 5/menit |
| Check-in | `GET check-ins/pending`, `POST check-ins/{id}/respond` | Sanctum + active | respond throttle `emergency_notify` |
| Demo | `GET demo/status`, `POST demo/earthquakes` | Sanctum + active | Default **OFF**; throttle `demo` 3/menit |

Middleware `active` = `App\Http\Middleware\EnsureUserIsActive` (akun `is_active=false` → 403 + hapus token).

## 6. Alur bisnis utama (wajib dipahami AI)

### 6.1 Gempa live (BMKG)

```
schedule everyMinute
  → FetchBmkgEarthquakesJob
  → EarthquakePollService (autogempa / gempaterkini / gempadirasakan)
  → BmkgEarthquakeNormalizer → fingerprint dedupe
  → EarthquakeIngestService → earthquake_events
  → MatchUsersForEarthquakeJob (SEMUA user dalam radius + lokasi tidak basi)
  → SafetyConfirmationService.ensurePending (BELUM_MERESPONS)
  → EarthquakeNotificationService + SendEarthquakeFcmNotificationJob
```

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
- Audit: tabel `emergency_notification_logs`.
- Alasan (`reason`): `sos`, `need_help`, `no_response`, `check_in_not_safe`, `check_in_no_response`.

## 8. Struktur folder penting

```
app/
  Console/Commands/     # bmkg:poll, selamet:demo-earthquake, selamet:simulate-match
  Http/Controllers/Api/
  Http/Requests/Api/    # semua extends ApiFormRequest
  Http/Middleware/      # EnsureUserIsActive, Authenticate (no web redirect)
  Jobs/                 # BMKG, match, FCM, Fonnte, check-in, safety escalation
  Models/
  Services/
    Bmkg/
    Location/
    Notification/       # FCM, Fonnte, EarthquakeNotification
    Safety/
    Sos/
    CheckIn/
    Demo/
  Support/ApiResponse.php
config/
  bmkg.php
  selamet.php           # safety hours, check-in, demo, location_max_age
  sanctum.php           # expiration token (default 30 hari)
database/migrations/
docs/
  API.md                # kontrak Flutter
  ARCHITECTURE.md
  DATABASE.md
  README.md             # indeks docs
storage/api-docs/openapi.json
tests/Feature/          # ApiSmoke, BMKG, Location, Safety/SOS, CheckIn, Demo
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
| `QUEUE_CONNECTION=database` | WA/FCM butuh worker |
| `FONNTE_TOKEN` | Kirim WhatsApp |
| `FCM_ENABLED` / `FCM_*` | Push ke Android |
| `SAFETY_NO_RESPONSE_HOURS` | Default 6 |
| `LOCATION_MAX_AGE_HOURS` | Default 24; `0` = matikan filter |
| `CHECK_IN_*` | Jadwal & eskalasi check-in |
| `DEMO_MODE_ENABLED` | Default false |
| `SANCTUM_TOKEN_EXPIRATION` | Menit; default 43200 (30 hari) |

## 12. Keamanan & batasan (jangan dilanggar)

1. **Ownership:** kontak, SOS, check-in, safety selalu filter `user_id` = auth user.
2. **Demo** tidak boleh notify user lain; tidak boleh aktif di production.
3. Endpoint yang memicu WA punya throttle (`sos`, `emergency_notify`).
4. Register/login di-throttle.
5. Token Sanctum ber-expiry.
6. User nonaktif tidak boleh pakai API (`middleware active`).
7. Jangan log secret (token Fonnte/FCM) ke repo.
8. Jangan ubah copy WA menjadi menuduh kecelakaan hanya karena tidak merespons.
9. Swagger “Try it out” butuh lokasi + kontak darurat + `queue:work` agar WA benar-benar terkirim.

## 13. Status fitur

| Fitur | Status |
|-------|--------|
| Auth Sanctum | ✅ |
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

- Ubah API → update `docs/API.md` **dan** `storage/api-docs/openapi.json`.
- Job notifikasi async → uji dengan `queue:work`, jangan anggap HTTP 201 = Fonnte sukses.
- Gempa live vs demo: live = match semua dalam radius; demo = hanya pemanggil + `source_feed=demo`.
- FormRequest API baru → extends `ApiFormRequest`.
- Jangan menambah broadcast gempa ke seluruh user.
- Prefer service di `app/Services/*` daripada logika gemuk di controller.
- Test feature relevan ada di `tests/Feature/*`.

---

**Nama proyek aplikasi:** SELAMET  
**Repo ini:** backend API saja (bukan kode Flutter).
