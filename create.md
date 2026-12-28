# JAGARA API — Spesifikasi Backend (Fondasi)

**JAGARA** = Jaga Kesehatan dan Kebugaran Raga  
Mulai: **17 Desember 2026**

Dokumen ini adalah brief resmi backend fondasi (auth, lokasi, gempa, SOS, pantau kondisi, komunitas, kontak).  
Arah produk (udara, lari, faskes, rename menu): lihat **`jagara.md`**.  
Ikuti kontrak di bawah apa adanya. Jangan menambah fitur di luar spek kecuali diminta.

---

## 0) Instruksi pengerjaan

1. Scaffold **Laravel 10** (PHP **^8.1**) + **Laravel Sanctum ^3.2**.
2. Kerjakan seluruh spek sampai feature test lulus.
3. Auth **hanya nomor HP** (tanpa email).
4. Hanya **backend** yang memanggil BMKG / InaTEWS. App mobile tidak boleh hit feed gempa.
5. Semua Form Request extend `ApiFormRequest`: gagal validasi → JSON **422** (bukan redirect HTML).
6. Semua response memakai envelope `ApiResponse`.
7. Paket wajib: `guzzlehttp/guzzle`, `phpoffice/phpspreadsheet`, `smalot/pdfparser`.
8. `QUEUE_CONNECTION=database`. Scheduler aktif (`schedule:run` tiap menit).
9. Bahasa pesan ke user: **Indonesia**.
10. Secret (Fonnte, FCM) hanya di `.env`, tidak di git.

---

## 1) Produk

**JAGARA** adalah API pusat untuk aplikasi Flutter Android:

- Registrasi / login HP + OTP WhatsApp (Fonnte)
- Update lokasi → matching gempa berbasis lokasi
- Poll multi-sumber BMKG/InaTEWS → dedupe → alert FCM
- Konfirmasi keselamatan (`AMAN` / `BUTUH_BANTUAN`) + eskalasi WA jika tidak respons
- SOS / darurat (WhatsApp Fonnte) — tipe bisa kesehatan atau bencana
- Pantau kondisi harian (check-in wellness)
- Mode komunitas RT/desa (roster NIK, gabung, antrean ACC, safety board)
- Mode demo gempa (non-production + flag env)

Modul lanjutan (udara, tracking lari, map faskes, profil medis, agregat komunitas sehat) direncanakan di `jagara.md` — **belum** wajib di sprint fondasi ini.

### Base URL

```
{APP_URL}/api/v1
```

### Header

| Header | Nilai |
|--------|-------|
| Accept | `application/json` |
| Content-Type | `application/json` |
| Authorization | `Bearer {token}` (endpoint privat) |

### Envelope

Sukses:

```json
{ "success": true, "message": "OK", "data": {} }
```

Error:

```json
{ "success": false, "message": "Pesan singkat", "errors": { "field": ["Detail"] } }
```

Validasi gagal selalu `message`: `"Data tidak valid."` + HTTP 422.

Kode HTTP: 200, 201, 202, 401, 403, 404, 422, 429, 500.

---

## 2) Stack & struktur

### Composer

- `php: ^8.1`
- `laravel/framework: ^10.0`
- `laravel/sanctum: ^3.2`
- `guzzlehttp/guzzle: ^7.2`
- `phpoffice/phpspreadsheet: ^5.x`
- `smalot/pdfparser: ^2.x`

### Folder inti

```
app/
  Console/Commands/
  Console/Kernel.php
  Http/Controllers/Api/
  Http/Middleware/EnsureUserIsActive.php
  Http/Requests/Api/
  Http/Resources/
  Jobs/
  Models/
  Providers/RouteServiceProvider.php
  Services/
    Auth/ Otp/ Bmkg/ Community/ CheckIn/ Demo/ Location/
    Notification/   # FcmService, FonnteService
  Support/          # ApiResponse, PhoneNumber, Nik
config/jagara.php
config/bmkg.php
config/fonnte.php
database/migrations/
routes/api.php      # prefix api + group v1
storage/api-docs/openapi.json
tests/Feature/
tests/Unit/
```

Route: middleware `api`, prefix `api`, file `routes/api.php`, group `v1`.

---

## 3) Middleware & throttle

### `active` = `EnsureUserIsActive`

- `is_active=false` → cabut token current + **403**
- Jika OTP register wajib dan `phone_verified_at` null → **403** (token tetap)

Privat: `middleware(['auth:sanctum', 'active'])`.

### Rate limiters

| Nama | Limit | Key |
|------|-------|-----|
| api | 60/min | user id atau IP |
| login | 5/min | `phone\|IP` |
| register | 5/min | IP |
| otp | 5/min | `phone\|IP` |
| sos | 5/min | user id atau IP |
| emergency_notify | 10/min | user id atau IP |
| demo | 3/min | user id atau IP |

---

## 4) Utilitas wajib

### `PhoneNumber`

- `normalize`: strip non-digit
- `canonical`: `62…` → `08…`; `8…` → `0…`
- `lookupVariants`: bentuk 08/62 untuk cek duplikat
- `forFonnte`: pakai canonical
- Rules: string, min 10, max 18, regex `/^(08\d{8,16}|62\d{8,16})$/`
- Pesan regex: nomor harus angka, diawali 08 atau 62, panjang 10–18 digit

### `Nik`

- `normalize`: strip non-digit
- Rules: size 16, regex `/^\d{16}$/`

### `ApiResponse`

- `success($data, $message = 'OK', $status = 200)`
- `error($message, $status = 400, $errors = null)`

---

## 5) Database

### `users`

| Kolom | Tipe | Catatan |
|-------|------|---------|
| id | BIGINT PK | |
| name | VARCHAR(100) | |
| phone | VARCHAR(20) UNIQUE | login |
| nik | VARCHAR(16) NULL UNIQUE | komunitas |
| phone_verified_at | TIMESTAMP NULL | |
| password | VARCHAR(255) | hashed |
| last_known_latitude / longitude | DECIMAL(10,7) NULL | |
| last_location_at | TIMESTAMP NULL | |
| last_location_accuracy_m | DECIMAL(8,2) NULL | |
| is_active | BOOLEAN DEFAULT true | |
| check_in_enabled | BOOLEAN DEFAULT true | |
| remember_token | | |
| timestamps | | |

Index koordinat + `last_location_at`. **Tanpa** kolom email.

### `emergency_contacts`

`user_id` FK cascade; `name`; `phone`; `relationship` nullable; `is_primary` default false; `notify_on_sos` default true; `notify_on_need_help` default true.  
**UNIQUE** `(user_id, phone)`.

### `user_locations`

`user_id` FK; lat/lon; `accuracy_m` nullable; `recorded_at`; `source` default `app`.  
Index `(user_id, recorded_at)`.

### `earthquake_events`

`fingerprint` CHAR(64) UNIQUE; `bmkg_datetime`; lat/lon; `magnitude` DECIMAL(4,2); `depth_km`; `region`; `potency`/`felt`/`shakemap_file` nullable; `shakemap_url` VARCHAR(500) nullable; `source_feed` VARCHAR(30); `raw_payload` JSON nullable; `alert_status` default `preliminary`; `primary_source_key`; `data_quality`; `official_event_ids` JSON; `narrative`; `parameter_variants` JSON; `is_stale` default false; `notified_at`; `parameters_updated_at`; `first_seen_at`; `last_updated_at`; timestamps.

### `earthquake_observations`

Per sumber. UNIQUE `(source_key, observation_fingerprint)`.  
Kolom: source_key/group/role, observation_fingerprint, source_event_id, earthquake_event_id FK nullOnDelete, match_status default `unmatched`, match_method, occurred_at, fetched_at, lat/lon, magnitude DECIMAL(5,3), depth, region/potency/felt/headline/narrative, shakemap, phase/source_status, data_quality default `unknown`, raw_payload/extra_fields JSON.

### `earthquake_source_health`

`source_key` UNIQUE; status; last_polled/success/failure/data; http_status; latency_ms; counts; consecutive_failures; totals; last_error.

### `earthquake_notifications`

UNIQUE `(earthquake_event_id, user_id, notification_type)`.  
Type default `earthquake_alert`; match_type; distance_km; title; body; payload JSON; status default `pending` (`pending`/`sent`/`failed`/`skipped_duplicate`); provider_message_id; error_message; sent_at.

### `safety_confirmations`

UNIQUE `(user_id, earthquake_event_id)`.  
Status default `BELUM_MERESPONS`; juga `AMAN`, `BUTUH_BANTUAN`.  
`responded_at`, `emergency_notified_at`, `no_response_notified_at`.

### `check_ins`

UNIQUE `(user_id, check_in_date)`.  
Status: `PENDING`, `YA`, `TIDAK`, `SKIPPED`.  
`sent_at`, `warned_at`, `responded_at`, `emergency_notified_at`.

### `communities`

`code` VARCHAR(80) UNIQUE; `name` VARCHAR(150); `type` default `rt` (`rt`/`rw`/`desa`/`instansi`/`other`); wilayah (province/regency/district/village); rw/rt; address_text; `owner_user_id` FK; `is_active` default true.

### `community_roster_entries`

UNIQUE `(community_id, nik)`. Status: `listed`/`linked`/`removed`.

### `community_memberships`

UNIQUE `(community_id, user_id)`. Role: `owner`/`admin`/`member`. Status: `active`/`pending`/`left`/`removed`.  
Manager = owner|admin + active.

### `community_join_requests`

nik, name, phone; password hashed (nullable untuk join dari akun yang sudah login); status `pending`/`approved`/`rejected`; `user_id` nullable; `reviewed_by`; `reviewed_at`; `rejection_reason`.

### `sos_reports`

`trigger_type`: `manual`/`safety_need_help`/`auto`.  
Status: `received`/`notifying`/`notified`/`failed`/`closed`.  
lat/lon wajib; accuracy; location_updated_at; message; reported_at; earthquake_event_id nullable.

### `device_tokens`

`token` VARCHAR(512) UNIQUE; platform default `android`; device_name; app_version; is_active; last_used_at; invalidated_at.

### `emergency_notification_logs`

user_id; FK opsional ke contact/sos/safety/check_in; channel default `fonnte`; target_phone; message; status; provider_response JSON; attempts; sent_at.

### `otp_codes`

phone; purpose (`register`/`emergency_contact`/`login`); code_hash; attempts; expires_at; verified_at; verification_token UNIQUE nullable; token_expires_at.

Plus tabel Laravel: `personal_access_tokens`, `jobs`, `failed_jobs`.

---

## 6) Routes (`/api/v1`)

### Publik

| Method | Path | Throttle |
|--------|------|----------|
| GET | `/docs` | — |
| GET | `/docs/openapi.json` | — |
| POST | `/auth/otp/send` | otp |
| POST | `/auth/otp/verify` | otp |
| POST | `/auth/register` | register |
| POST | `/auth/login` | login |
| POST | `/communities/preview-join` | register |
| POST | `/communities/register` | register |

### Privat (`auth:sanctum` + `active`)

| Method | Path | Throttle |
|--------|------|----------|
| GET | `/auth/me` | |
| POST | `/auth/logout` | |
| PUT | `/auth/password` | login |
| GET | `/earthquakes/latest` | |
| GET | `/earthquakes` | |
| GET | `/earthquakes/{id}` | |
| POST | `/locations` | |
| GET | `/locations/latest` | |
| POST | `/device-tokens` | |
| DELETE | `/device-tokens` | |
| GET | `/emergency-contacts` | |
| POST | `/emergency-contacts` | |
| PUT | `/emergency-contacts/{id}` | |
| DELETE | `/emergency-contacts/{id}` | |
| POST | `/safety-confirmations` | emergency_notify |
| GET | `/safety-confirmations` | |
| POST | `/sos` | sos |
| GET | `/sos` | |
| GET | `/sos/{id}` | |
| GET | `/check-ins/settings` | |
| PUT | `/check-ins/settings` | |
| GET | `/check-ins/pending` | |
| POST | `/check-ins/{id}/respond` | emergency_notify |
| GET | `/communities/mine` | |
| POST | `/communities/join` | |
| POST | `/communities` | |
| GET | `/communities/{id}` | |
| GET | `/communities/{id}/roster` | |
| POST | `/communities/{id}/roster` | |
| GET | `/communities/{id}/join-requests` | |
| POST | `/communities/{id}/join-requests/{requestId}/approve` | |
| POST | `/communities/{id}/join-requests/{requestId}/reject` | |
| GET | `/communities/{id}/safety-board` | |

`{id}` / `{requestId}` → numeric.

---

## 7) Validasi

### Auth / OTP

**Register:** name required max 100; phone PhoneNumber (+ cek duplikat via lookupVariants); password min 8 confirmed. Phone di-canonicalize.

**Login:** phone; password; device_name optional max 100.

**Send OTP:** phone; purpose nullable in `register`,`emergency_contact`,`login`.

**Verify OTP:** phone; code min 4 max 8; purpose sama.

**Change password:** current_password; password min 8 confirmed, berbeda dari current.

### Lainnya

**Location:** lat -90..90; lon -180..180; accuracy_m >=0; recorded_at date optional.

**Device token:** token max 512; platform `android`|`ios`; device_name/app_version optional. DELETE body: `{ "token" }`.

**Safety:** earthquake_event_id exists; status `AMAN`|`BUTUH_BANTUAN`; lat/lon/note optional.

**SOS:** trigger_type `manual`|`safety_need_help`|`auto`; lat/lon required; message max 1000; earthquake_event_id optional (0 → null).

**Check-in settings:** `enabled` boolean.

**Check-in respond:** answer `YA`|`TIDAK` (terima variasi case); lat/lon optional.

**Demo:** mode `near_me`|`clone_latest`; magnitude 1–10; offset_km 0–300; depth_km 1–700; lat/lon/sync optional.

**Emergency contact store:** name; phone unique per user; relationship optional; flags boolean; `verification_token` wajib jika OTP kontak aktif (min 20 max 80).

**Create community:** name max 150; type optional; **district + village required**; roster optional (max 2000 rows, tiap row NIK 16 digit).

**Preview/join:** code max 80; NIK 16 digit. Code di-uppercase.

**Register komunitas (publik):** code, nik unique users, name, phone unique users, password confirmed.

**Import roster:** `roster` array **atau** `file` (csv/txt/xlsx/xls/ods/pdf, max 10MB).

**Reject join:** reason optional max 255.

---

## 8) Perilaku bisnis

### Auth + OTP

1. Register → buat user. Jika OTP wajib: `phone_verified_at=null`, kirim OTP, `token=null`. Jika tidak wajib: langsung Sanctum token.
2. Verify OTP `register` → set verified + `access_token`.
3. Send OTP: cooldown, hapus OTP unverified lama, hash code, kirim WA.
4. Login gagal jika inactive; jika OTP wajib & belum verified → 403.
5. Kontak darurat: OTP `emergency_contact` → `verification_token` sekali pakai saat store.

### Gempa BMKG

Lihat **§9** (URL + config lengkap).

Alur: poll → normalisasi → reconcile → alert decision → match user (Haversine, radius, usia lokasi) → buat `BELUM_MERESPONS` → FCM → catat notifikasi (unique). Attribution BMKG.

### Safety / SOS / Fonnte

- `BUTUH_BANTUAN` / SOS → job notifikasi WA.
- Kirim **teks dulu**, pin lokasi **request terpisah** (jangan digabung).
- Setelah `SAFETY_NO_RESPONSE_HOURS` (default 6): WA “belum respons” — **bukan** bukti kecelakaan.
- Opsional WA ke owner/admin komunitas (`COMMUNITY_NOTIFY_MANAGERS_ON_ALERT`), dedupe nomor dengan kontak darurat.

### Check-in

- Jadwal harian `CHECK_IN_TIME` + timezone.
- Warning setelah `CHECK_IN_WARNING_HOURS`; WA setelah + `CHECK_IN_EMERGENCY_HOURS`.
- Jawab `TIDAK` → WA langsung.
- `enabled=false` → pending jadi `SKIPPED`.

### Komunitas

**Buat (auth):** generate code (prefix `ID`, pola wilayah+RT). Satu owner tidak boleh duplikat district+village+rt. Membership owner active.

**Preview (publik):** `{code,nik}` → `nik_listed` + message.

**Register (publik, akun baru):**  
- phone/nik sudah ada → error (arahkan login lalu gabung)  
- listed → user+membership+link roster (+OTP) → 201 `registered`  
- unlisted → join request pending → 202 `pending_approval`

**Join (auth, sudah login) `POST /communities/join`:** body hanya `{code,nik}`  
- sudah anggota → error  
- user.nik beda → error  
- listed → 200 `joined`  
- unlisted → 202 `pending_approval` (pakai data akun; jangan minta password lagi)

**Approve:** jika ada `user_id` → attach membership; jika tidak → buat user dari request (password sudah hashed, jangan hash ulang).  
**Reject:** status + reason.  
**Roster:** JSON dan/atau file.  
**Safety board:** manager only; BUTUH_BANTUAN diprioritaskan.

### Demo

- Off di production selalu.
- Butuh `DEMO_MODE_ENABLED=true`.
- Hanya notify pemanggil (`onlyUserId`).
- Mode `near_me` / `clone_latest`.

---

## 9) Integrasi eksternal (URL lengkap)

### 9.1 BMKG / InaTEWS — 6 feed

| key | group | role | adapter | quality | poll | URL |
|-----|-------|------|---------|---------|------|-----|
| lastql | inatews | early_detection | inatews_geojson | preliminary | 30s | `https://bmkg-content-inatews.storage.googleapis.com/lastQL.json` |
| datagempa | inatews | disseminated | inatews_datagempa | confirmed | 60s | `https://bmkg-content-inatews.storage.googleapis.com/datagempa.json` |
| gempaql | inatews | history | inatews_geojson | reference | 300s | `https://bmkg-content-inatews.storage.googleapis.com/gempaQL.json` |
| autogempa | opendata | latest | opendata_infogempa | confirmed | 60s | `https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json` |
| gempaterkini | opendata | significant | opendata_infogempa | reference | 120s | `https://data.bmkg.go.id/DataMKG/TEWS/gempaterkini.json` |
| gempadirasakan | opendata | felt | opendata_infogempa | felt | 120s | `https://data.bmkg.go.id/DataMKG/TEWS/gempadirasakan.json` |

Shakemap base: `https://static.bmkg.go.id/`

Role priority: disseminated 100 → latest 85 → felt 75 → significant 65 → early_detection 45 → history 25.

Reconciliation default: time 120s, distance 50 km, magnitude 0.5, depth 30 km, wajib kesepakatan magnitude, lookback kandidat 48 jam.

Alert default: min magnitude 3.0; notify preliminary/confirmed on; uncertain/update/history off.

Open Data tidak punya ID stabil → fingerprint dari DateTime+koordinat+magnitude+kedalaman. HTTP timeout 10s, retry 2. Hormati ~60 req/menit/IP BMKG.

Contoh payload Open Data (`autogempa`):

```json
{
  "Infogempa": {
    "gempa": {
      "DateTime": "2026-12-10T10:53:29+00:00",
      "Coordinates": "-8.54,116.04",
      "Magnitude": "3.6",
      "Kedalaman": "7 km",
      "Wilayah": "...",
      "Potensi": "...",
      "Dirasakan": "III Kota Mataram , ...",
      "Shakemap": "20261210175329.mmi.jpg"
    }
  }
}
```

### 9.2 Fonnte (WhatsApp)

- Base: `https://api.fonnte.com`
- Kirim: `POST https://api.fonnte.com/send`
- Header: `Authorization: {FONNTE_TOKEN}` (tanpa Bearer)
- Body form: `target`, `countryCode` (default 62), `message`, optional `location`, `preview=false`
- Teks dan pin lokasi = **2 request terpisah**

### 9.3 Firebase Cloud Messaging

- Endpoint: `POST https://fcm.googleapis.com/v1/projects/{FCM_PROJECT_ID}/messages:send`
- Auth: service account JWT → OAuth access token
- Credentials file: `storage/app/firebase-credentials.json`
- Token invalid → nonaktifkan baris `device_tokens`

---

## 10) Contoh request penting

### Register

`POST /auth/register`

```json
{
  "name": "Budi Santoso",
  "phone": "081234567890",
  "password": "Password123!",
  "password_confirmation": "Password123!"
}
```

### Login

```json
{ "phone": "081234567890", "password": "Password123!", "device_name": "Pixel 8" }
```

### Lokasi

```json
{
  "latitude": -6.2,
  "longitude": 106.8166667,
  "accuracy_m": 12.5,
  "recorded_at": "2026-12-17T01:00:00+00:00"
}
```

### Safety

```json
{
  "earthquake_event_id": 42,
  "status": "AMAN",
  "latitude": -6.2,
  "longitude": 106.8166667
}
```

### SOS

```json
{
  "trigger_type": "manual",
  "latitude": -6.2,
  "longitude": 106.8166667,
  "message": "Terjebak di dalam gedung"
}
```

### Kontak darurat

```json
{
  "name": "Ibu",
  "phone": "081298765432",
  "relationship": "keluarga",
  "is_primary": true,
  "notify_on_sos": true,
  "notify_on_need_help": true,
  "verification_token": "..."
}
```

### Buat komunitas

```json
{
  "name": "RT 05 Melati",
  "type": "rt",
  "district": "Sukajadi",
  "village": "Pasteur",
  "rt": "05",
  "rw": "02",
  "roster": [{ "nik": "3201010101010001", "name": "Budi" }]
}
```

### Gabung (sudah login)

```json
{ "code": "ID-2026-SUKAJADI-PASTEUR-RT05", "nik": "3201010101010001" }
```

### Demo gempa

```json
{
  "mode": "near_me",
  "magnitude": 5.2,
  "offset_km": 15,
  "depth_km": 10,
  "sync": true
}
```

### UserResource fields

`id`, `name`, `phone`, `nik`, `phone_verified_at`, `phone_verified`, last known location fields, `is_active`, `check_in_enabled`, `created_at`.

---

## 11) Jobs & schedule

### Jobs

1. `FetchBmkgEarthquakesJob`
2. `MatchUsersForEarthquakeJob` (opsional `onlyUserId`)
3. `SendEarthquakeFcmNotificationJob`
4. `SendCheckInFcmJob`
5. `CreateDailyCheckInsJob`
6. `ProcessCheckInEscalationsJob`
7. `ProcessUnansweredSafetyConfirmationsJob`
8. `NotifyEmergencyContactsJob`
9. `SendFonnteMessageJob`

### Schedule

| Job | Kapan |
|-----|-------|
| FetchBmkgEarthquakesJob | everyMinute, withoutOverlapping(5) |
| ProcessUnansweredSafetyConfirmationsJob | everyFifteenMinutes |
| CreateDailyCheckInsJob | dailyAt(check_in.time) + timezone, if enabled |
| ProcessCheckInEscalationsJob | everyFifteenMinutes, if enabled |

### Artisan

- `bmkg:poll {--feed=*} {--sync} {--queue} {--force}`
- `jagara:demo-earthquake {user_id} {--mode=} {--magnitude=} {--offset_km=}`
- `jagara:simulate-match {earthquake_id?} {--sync}`

---

## 12) Environment

```
APP_NAME=JAGARA
APP_ENV=local
QUEUE_CONNECTION=database
DB_DATABASE=jagara

BMKG_POLL_INTERVAL_SECONDS=60
BMKG_HTTP_TIMEOUT=10
BMKG_HTTP_RETRY=2
BMKG_PROXIMITY_RADIUS_KM=200
BMKG_SHAKEMAP_BASE_URL=https://static.bmkg.go.id/

BMKG_FEED_LASTQL=https://bmkg-content-inatews.storage.googleapis.com/lastQL.json
BMKG_FEED_DATAGEMPA=https://bmkg-content-inatews.storage.googleapis.com/datagempa.json
BMKG_FEED_GEMPAQL=https://bmkg-content-inatews.storage.googleapis.com/gempaQL.json
BMKG_FEED_AUTOGEMPA=https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json
BMKG_FEED_GEMPATERKINI=https://data.bmkg.go.id/DataMKG/TEWS/gempaterkini.json
BMKG_FEED_GEMPADIRASAKAN=https://data.bmkg.go.id/DataMKG/TEWS/gempadirasakan.json

BMKG_SOURCE_LASTQL_ENABLED=true
BMKG_SOURCE_DATAGEMPA_ENABLED=true
BMKG_SOURCE_GEMPAQL_ENABLED=true
BMKG_SOURCE_AUTOGEMPA_ENABLED=true
BMKG_SOURCE_GEMPATERKINI_ENABLED=true
BMKG_SOURCE_GEMPADIRASAKAN_ENABLED=true

BMKG_POLL_LASTQL_SECONDS=30
BMKG_POLL_DATAGEMPA_SECONDS=60
BMKG_POLL_GEMPAQL_SECONDS=300
BMKG_POLL_AUTOGEMPA_SECONDS=60
BMKG_POLL_GEMPATERKINI_SECONDS=120
BMKG_POLL_GEMPADIRASAKAN_SECONDS=120
BMKG_LASTQL_MAX_ITEMS=50
BMKG_GEMPAQL_LOOKBACK_HOURS=24
BMKG_GEMPAQL_MAX_ITEMS=100
BMKG_GEMPATERKINI_MAX_ITEMS=20
BMKG_GEMPADIRASAKAN_MAX_ITEMS=30

BMKG_RECONCILE_TIME_TOLERANCE_SECONDS=120
BMKG_RECONCILE_DISTANCE_TOLERANCE_KM=50
BMKG_RECONCILE_MAGNITUDE_TOLERANCE=0.5
BMKG_RECONCILE_DEPTH_TOLERANCE_KM=30
BMKG_RECONCILE_REQUIRE_MAGNITUDE=true
BMKG_RECONCILE_LOOKBACK_HOURS=48

BMKG_ALERT_MIN_MAGNITUDE=3.0
BMKG_ALERT_NOTIFY_PRELIMINARY=true
BMKG_ALERT_NOTIFY_CONFIRMED=true
BMKG_ALERT_NOTIFY_UNCERTAIN=false
BMKG_ALERT_NOTIFY_ON_UPDATE=false
BMKG_ALERT_NOTIFY_HISTORY_ONLY=false

FONNTE_BASE_URL=https://api.fonnte.com
FONNTE_TOKEN=
FONNTE_COUNTRY_CODE=62
FONNTE_HTTP_TIMEOUT=15

FCM_ENABLED=false
FCM_PROJECT_ID=
FCM_CREDENTIALS_PATH=storage/app/firebase-credentials.json
FCM_HTTP_TIMEOUT=15

SANCTUM_TOKEN_EXPIRATION=43200
SAFETY_NO_RESPONSE_HOURS=6
LOCATION_MAX_AGE_HOURS=24

COMMUNITY_MODE_ENABLED=true
COMMUNITY_CODE_PREFIX=ID
COMMUNITY_NOTIFY_MANAGERS_ON_ALERT=true

CHECK_IN_ENABLED=true
CHECK_IN_TIME=08:00
CHECK_IN_TIMEZONE=Asia/Jakarta
CHECK_IN_QUESTION="Apakah kamu aman hari ini?"
CHECK_IN_WARNING_HOURS=36
CHECK_IN_EMERGENCY_HOURS=6

DEMO_MODE_ENABLED=false
DEMO_EARTHQUAKE_MAGNITUDE=5.0
DEMO_EARTHQUAKE_OFFSET_KM=15
DEMO_EARTHQUAKE_DEPTH_KM=10

OTP_LENGTH=6
OTP_EXPIRE_MINUTES=5
OTP_RESEND_COOLDOWN_SECONDS=60
OTP_MAX_ATTEMPTS=5
OTP_VERIFICATION_TOKEN_MINUTES=15
OTP_REQUIRED_ON_REGISTER=true
OTP_REQUIRED_ON_EMERGENCY_CONTACT=true
```

Config mirror: `config/jagara.php`, `config/bmkg.php`, `config/fonnte.php`.

Disclaimer produk: *JAGARA adalah sistem informasi pendukung dan bukan pengganti peringatan resmi BMKG / layanan darurat medis.*

---

## 13) Urutan bangun

1. Laravel + Sanctum + ApiResponse + PhoneNumber + Nik + ApiFormRequest  
2. Migrasi  
3. Auth + OTP + middleware + throttle  
4. Locations + device tokens  
5. Emergency contacts  
6. BMKG multi-source + jobs + schedule  
7. Safety + SOS + Fonnte  
8. Check-in  
9. Community full  
10. Demo  
11. OpenAPI `/docs`  
12. Feature tests  

---

## 14) Acceptance test (minimal)

- Register → OTP verify → me / logout / ganti password  
- Login blocked: inactive / unverified  
- Location update + latest  
- Emergency contacts (+ verification token bila OTP on)  
- Safety AMAN / BUTUH_BANTUAN  
- SOS create  
- Check-in settings / pending / respond  
- Community create + roster import  
- Listed NIK register langsung  
- Unlisted → pending → approve (bisa login)  
- Logged-in join listed tanpa akun baru  
- Logged-in unlisted → pending → approve tanpa duplikat user  
- Demo off di production; on lokal  
- Unit normalizer / fingerprint BMKG  
- Smoke: envelope + 401 tanpa token  

Jalankan: `php artisan test`.

---

## 15) Prompt singkat untuk agent

```text
Bangun API JAGARA sesuai create.md (+ arah produk di jagara.md).
JAGARA = Jaga Kesehatan dan Kebugaran Raga. Mulai 17 Desember 2026.
Laravel 10 + Sanctum, auth HP saja.
Fondasi: semua route /api/v1 di create.md, BMKG (6 URL), Fonnte, FCM,
komunitas (termasuk POST /communities/join), demo gempa.
Jangan modul obat. Modul udara/lari/faskes belakangan sesuai jagara.md.
Kerjakan bertahap sesuai §13, tes di akhir.
```
