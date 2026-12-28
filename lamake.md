# JAGARA — Brief bangun proyek baru

**JAGARA** = **Ja**ga Kesehatan dan Kebugaran **Ra**ga  
Mulai: **17 Desember 2026**

Dokumen ini adalah kontrak untuk membangun **dari nol**:
1. Backend **Laravel 10** + Sanctum (`/api/v1`)
2. App Android **Flutter** (nama tampilan **JAGARA**)

Ikuti kontrak di bawah. Jangan menambah fitur di luar spek kecuali diminta.

Tagline: *Jaga raga. Jaga warga. Siap saat darurat.*

---

## 0) Instruksi pengerjaan

1. Scaffold Laravel 10 (PHP ^8.1) + Sanctum ^3.2, dan Flutter app terpisah.
2. Auth **hanya nomor HP** (tanpa email).
3. Hanya backend yang memanggil BMKG / InaTEWS, Open-Meteo (udara), dan Overpass/OSM (faskes). App mobile tidak hit feed gempa langsung.
4. Semua Form Request extend `ApiFormRequest` → validasi gagal = JSON **422**.
5. Semua response memakai envelope `ApiResponse`.
6. Paket API: `guzzlehttp/guzzle`, `phpoffice/phpspreadsheet`, `smalot/pdfparser`.
7. `QUEUE_CONNECTION=database`. Scheduler aktif (`schedule:run` tiap menit).
8. Bahasa pesan ke user: **Indonesia**.
9. Secret (Fonnte, FCM) hanya di `.env`, tidak di git.
10. Feature test wajib untuk alur utama.
11. OpenAPI + Swagger UI di `/api/v1/docs` dan `/api/v1/docs/openapi.json`.

### Yang tidak dibuat di spek ini

- Modul obat / resep / telemedicine / diagnosis
- Tracking lari/jalan (start–stop GPS) dan ringkasan aktivitas
- Profil medis (golongan darah, alergi, catatan)
- Endpoint monitoring internal BMKG untuk client

---

## 1) Produk

**JAGARA** menggabungkan **siaga gempa** (first-class) dengan **kesehatan harian** (udara + faskes + pantau kondisi + darurat).

| Bukan | Ya |
|-------|-----|
| App resep obat | Udara, faskes, pantau kondisi, darurat |
| Ganti total app gempa | Gempa tetap: alert, konfirmasi, SOS, safety board |
| Janji IGD realtime | Daftar faskes OSM + jarak lurus (bukan rute jalan) |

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

Validasi gagal: `message` = `"Data tidak valid."` + HTTP 422.

Kode HTTP: 200, 201, 202, 401, 403, 404, 422, 429, 500 / 502 (upstream udara/faskes).

---

## 2) Stack & struktur API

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
  Services/
    Auth/ Otp/ Bmkg/ Community/ CheckIn/ Location/
    Health/          # AirQualityService, FaskesService
    Notification/    # FcmService, FonnteService
  Support/           # ApiResponse, PhoneNumber, Nik, Haversine
config/jagara.php    # (atau setara) + jagara_health.php
config/bmkg.php
config/fonnte.php
database/migrations/
routes/api.php
storage/api-docs/openapi.json
tests/Feature/
```

Route: middleware `api`, prefix `api`, group `v1` di `routes/api.php`.

---

## 3) Middleware & throttle

### `active` = `EnsureUserIsActive`

- `is_active=false` → cabut token + **403**
- OTP register wajib dan `phone_verified_at` null → **403**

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

- Normalize / canonical `08…` / `62…`
- Lookup variants untuk cek duplikat
- Rules: min 10, max 18, regex `/^(08\d{8,16}|62\d{8,16})$/`

### `Nik`

- 16 digit, strip non-digit

### `ApiResponse`

- `success($data, $message = 'OK', $status = 200)`
- `error($message, $status = 400, $errors = null)`

### `Haversine`

- Jarak km antar koordinat (untuk faskes)

---

## 5) Database (inti)

### `users`

id, name, phone UNIQUE, nik NULL UNIQUE, phone_verified_at, password,  
last_known_latitude/longitude, last_location_at, last_location_accuracy_m,  
is_active default true, check_in_enabled default true, timestamps.  
**Tanpa** email. **Tanpa** kolom profil medis / share aktivitas.

### Tabel lain (wajib)

| Tabel | Fungsi |
|-------|--------|
| `emergency_contacts` | Kontak darurat; UNIQUE `(user_id, phone)` |
| `user_locations` | Riwayat lokasi |
| `earthquake_events` | Gempa dedupe BMKG |
| `earthquake_observations` | Observasi per sumber |
| `earthquake_source_health` | Kesehatan poll sumber |
| `earthquake_notifications` | Log FCM alert |
| `safety_confirmations` | AMAN / BUTUH_BANTUAN / BELUM_MERESPONS |
| `check_ins` | Pantau kondisi harian YA/TIDAK/PENDING/SKIPPED |
| `communities` | RT/desa/instansi + kode unik |
| `community_roster_entries` | Roster NIK |
| `community_memberships` | Role owner/admin/member |
| `community_join_requests` | Antrean ACC |
| `sos_reports` | Laporan darurat |
| `device_tokens` | FCM |
| `emergency_notification_logs` | Log WA Fonnte |
| `otp_codes` | OTP register / emergency_contact |
| `personal_access_tokens`, `jobs`, `failed_jobs` | Sanctum + queue |

---

## 6) Endpoint lengkap (`/api/v1`)

### Publik

| Method | Path | Throttle | Keterangan |
|--------|------|----------|------------|
| GET | `/docs` | — | Swagger UI |
| GET | `/docs/openapi.json` | — | Spec OpenAPI |
| POST | `/auth/otp/send` | otp | Kirim/resend OTP |
| POST | `/auth/otp/verify` | otp | Verifikasi OTP |
| POST | `/auth/register` | register | Buat akun + kirim OTP (belum token) |
| POST | `/auth/login` | login | Login HP + password → token |
| POST | `/communities/preview-join` | register | Cek kode + NIK di roster |
| POST | `/communities/register` | register | Daftar warga via kode komunitas |

### Privat (`auth:sanctum` + `active`)

| Method | Path | Throttle | Keterangan |
|--------|------|----------|------------|
| GET | `/auth/me` | | Profil |
| POST | `/auth/logout` | | Cabut token |
| PUT | `/auth/password` | login | Ganti password |
| POST | `/locations` | | Update lokasi → matching gempa |
| GET | `/locations/latest` | | Lokasi terakhir |
| GET | `/earthquakes/latest` | | Gempa terbaru relevan |
| GET | `/earthquakes` | | Riwayat (paginasi, filter magnitudo) |
| GET | `/earthquakes/{id}` | | Detail |
| POST | `/device-tokens` | | Daftar/update FCM |
| DELETE | `/device-tokens` | | Hapus token device |
| GET | `/emergency-contacts` | | Daftar kontak |
| POST | `/emergency-contacts` | | Tambah (OTP emergency_contact bila perlu) |
| PUT | `/emergency-contacts/{id}` | | Ubah |
| DELETE | `/emergency-contacts/{id}` | | Hapus |
| POST | `/safety-confirmations` | emergency_notify | AMAN / BUTUH_BANTUAN |
| GET | `/safety-confirmations` | | Status untuk event gempa |
| GET | `/check-ins/settings` | | Saklar pantau kondisi |
| PUT | `/check-ins/settings` | | `enabled` true/false |
| GET | `/check-ins/pending` | | Check-in menunggu jawaban |
| POST | `/check-ins/{id}/respond` | emergency_notify | Jawab YA / TIDAK |
| POST | `/sos` | sos | Kirim darurat |
| GET | `/sos` | | Riwayat SOS user |
| GET | `/sos/{id}` | | Detail SOS |
| POST | `/communities` | | Buat komunitas (pengelola) |
| GET | `/communities/mine` | | Komunitas saya |
| POST | `/communities/join` | | Gabung (akun sudah login) |
| GET | `/communities/{id}` | | Detail komunitas |
| GET | `/communities/{id}/roster` | | Lihat roster (pengelola) |
| POST | `/communities/{id}/roster` | | Import roster CSV/XLSX/PDF/JSON |
| GET | `/communities/{id}/join-requests` | | Antrean (pengelola) |
| POST | `/communities/{id}/join-requests/{requestId}/approve` | | ACC |
| POST | `/communities/{id}/join-requests/{requestId}/reject` | | Tolak + reason opsional |
| GET | `/communities/{id}/safety-board` | | Papan AMAN/BUTUH_BANTUAN/BELUM_MERESPONS |
| GET | `/air-quality` | | Kualitas udara lokasi user |
| GET | `/faskes/nearby` | | Faskes terdekat (OSM) |
| GET | `/demo/status` | | Status mode demo gempa |
| POST | `/demo/earthquakes` | demo | Simulasi gempa dekat user |

### Ringkasan cepat (copy-paste)

```
POST   /auth/otp/send
POST   /auth/otp/verify
POST   /auth/register
POST   /auth/login
GET    /auth/me
POST   /auth/logout
PUT    /auth/password

POST   /locations
GET    /locations/latest

GET    /earthquakes/latest
GET    /earthquakes
GET    /earthquakes/{id}

POST   /device-tokens
DELETE /device-tokens

GET    /emergency-contacts
POST   /emergency-contacts
PUT    /emergency-contacts/{id}
DELETE /emergency-contacts/{id}

POST   /safety-confirmations
GET    /safety-confirmations

GET    /check-ins/settings
PUT    /check-ins/settings
GET    /check-ins/pending
POST   /check-ins/{id}/respond

POST   /sos
GET    /sos
GET    /sos/{id}

POST   /communities/preview-join
POST   /communities/register
POST   /communities
GET    /communities/mine
POST   /communities/join
GET    /communities/{id}
GET    /communities/{id}/roster
POST   /communities/{id}/roster
GET    /communities/{id}/join-requests
POST   /communities/{id}/join-requests/{requestId}/approve
POST   /communities/{id}/join-requests/{requestId}/reject
GET    /communities/{id}/safety-board

GET    /air-quality
GET    /faskes/nearby

GET    /demo/status
POST   /demo/earthquakes

GET    /docs
GET    /docs/openapi.json
```

---

## 7) Kontrak modul kesehatan

### `GET /air-quality`

Query opsional: `latitude`, `longitude`.  
Jika kosong → pakai `last_known_*` user. Belum ada lokasi → **422**.  
Upstream: Open-Meteo Air Quality (`us_aqi`, `pm2_5`, `pm10`).  
Response data minimal: `aqi_us`, `category`, `color`, `advice`, `pm2_5`, `pm10`, `source`, `disclaimer`.  
Upstream gagal → **502**.

### `GET /faskes/nearby`

Query: `latitude`, `longitude` (opsional, fallback last_known), `radius_m` (500–20000, default 5000), `type` opsional (`hospital|clinic|puskesmas|dentist|other`).  
Upstream: Overpass (OpenStreetMap).  
Response: `items[]` (name, type, lat/lon, distance_km, address?, phone?), `center`, `disclaimer`.  
Jarak = **lurus** (Haversine), bukan rute jalan.  
Upstream gagal → **502**.

### Demo gempa

Untuk uji alert/safety/SOS tanpa berada di lokasi gempa BMKG.

- Default **OFF**. Nyalakan lokal: `DEMO_MODE_ENABLED=true`. Di **production selalu off**.
- Hanya menotifikasi **user pemanggil** (`source_feed=demo`), bukan broadcast radius.
- `GET /demo/status` → `enabled`, modes, defaults, `user_has_location`.
- `POST /demo/earthquakes` body opsional:

```json
{
  "mode": "near_me",
  "magnitude": 5.2,
  "offset_km": 15,
  "depth_km": 10,
  "latitude": -6.2088,
  "longitude": 106.8456,
  "sync": true
}
```

| Field | Aturan |
|-------|--------|
| mode | `near_me` (default) atau `clone_latest` |
| magnitude | 1–10 |
| offset_km | 0–300 |
| depth_km | 1–700 |
| latitude / longitude | opsional; jika diisi, lokasi user ikut di-update |
| sync | default true — matching langsung |

CLI: `php artisan selamet:demo-earthquake {user_id} --mode=near_me --magnitude=5.0 --offset_km=15`  
(alias nama command boleh `jagara:demo-earthquake` jika di-rename konsisten brand.)

---

## 8) Alur penting (API)

### Register

1. `POST /auth/register` → akun + OTP WA  
2. `POST /auth/otp/verify` → `phone_verified_at` + `access_token`  
3. Simpan token di secure storage Flutter

### Gempa

1. Scheduler poll BMKG/InaTEWS → dedupe → `earthquake_events`  
2. Matching lokasi user → FCM `earthquake_alert`  
3. User `POST /safety-confirmations` (`AMAN` / `BUTUH_BANTUAN`)  
4. BELUM_MERESPONS lama → WA ke kontak (Fonnte)  
5. Pengelola: `GET /communities/{id}/safety-board`

### Darurat (SOS)

`POST /sos` → notifikasi kontak darurat (+ pengelola komunitas jika aktif).  
UX mobile: label **Darurat** (bukan “SOS” kaku).

### Pantau kondisi

Check-in harian YA/TIDAK. UX: **Pantau**.  
`enabled=false` → skip FCM/WA absen untuk user itu.

### Komunitas

Pengelola buat komunitas + import roster NIK.  
Warga preview/register publik atau `join` setelah login.  
NIK tidak di roster → `pending_approval` (202).

---

## 9) App Flutter (JAGARA)

### Stack

Flutter + Riverpod + GoRouter + Dio (atau setara).  
Base URL mengarah ke `/api/v1`. Bearer token otomatis.

### Menu / UX

| UI | Fungsi |
|----|--------|
| Beranda | Udara + faskes preview + aksi cepat + kartu gempa jika relevan |
| Darurat | Konfirmasi lalu kirim SOS |
| Pantau | Check-in pending + settings |
| Gempa / Keselamatan | Detail event + konfirmasi AMAN/BUTUH_BANTUAN |
| Kontak | CRUD emergency contacts |
| Komunitas | Mine, join, (pengelola) roster / join-requests / safety board |
| Panduan | Konten lokal: siaga gempa + P3K dasar **tanpa obat** |
| Akun | Profil, ganti password, logout |

### Beranda (urutan)

1. Sapaan + status lokasi  
2. Kartu **kualitas udara**  
3. Kartu **faskes terdekat** (2 item preview)  
4. Tombol besar **Darurat**  
5. Banner pantau kondisi jika ada pending  
6. Tools: Kontak · Pantau · Keselamatan · Panduan  

Pull-to-refresh invalidasi gempa, check-in, udara, faskes.  
Update lokasi → refresh udara + faskes.

### Brand

- Nama app: **JAGARA**  
- Warna: hijau sehat / teal (hindari ungu generik)  
- Tone: hangat; tegas saat darurat  
- Merah hanya untuk aksi darurat  

---

## 10) Jobs / scheduler (backend)

- Poll sumber gempa BMKG/InaTEWS (interval konfigurabel)
- Matching lokasi → FCM
- Eskalasi safety BELUM_MERESPONS
- Kirim / escalate check-in harian
- Flush antrian notifikasi WA (Fonnte)

Attribution BMKG wajib di app & docs.

---

## 11) Config / env (inti)

```
APP_URL=
DB_*
FONNTE_TOKEN=
FCM_* / FIREBASE_*
BMKG_* (sumber feed sesuai config/bmkg.php)
JAGARA_AIR_QUALITY_URL=https://air-quality-api.open-meteo.com/v1/air-quality
JAGARA_OVERPASS_URL=https://overpass-api.de/api/interpreter
JAGARA_FASKES_RADIUS_M=5000
COMMUNITY_NOTIFY_MANAGERS_ON_ALERT=true
DEMO_MODE_ENABLED=false
DEMO_EARTHQUAKE_MAGNITUDE=5.0
DEMO_EARTHQUAKE_OFFSET_KM=15
DEMO_EARTHQUAKE_DEPTH_KM=10
QUEUE_CONNECTION=database
```

---

## 12) Docs & uji

1. `storage/api-docs/openapi.json` selaras dengan semua route di atas.  
2. Swagger UI: `/api/v1/docs`.  
3. Markdown ringkas opsional: `docs/API.md`.  
4. Feature tests minimal: auth, lokasi, gempa read, SOS, check-in, komunitas join, demo gempa (flag on), air-quality (Http::fake), faskes nearby (Http::fake).

---

## 13) Prompt agent (salin)

```text
Bangun proyek baru JAGARA mulai 17 Desember 2026 sesuai lamake.md.

JAGARA = Jaga Kesehatan dan Kebugaran Raga.
Stack: Laravel 10 API (/api/v1, Sanctum, HP+OTP) + Flutter Android.
Gempa BMKG first-class + mode demo gempa (default off; production selalu off; hanya notify pemanggil).
Modul sehat wajib: GET /air-quality dan GET /faskes/nearby.
UX: Darurat, Pantau, faskes, udara, komunitas, kontak, panduan tanpa obat, tombol simulasi gempa (demo).
Jangan buat: tracking lari, profil medis, endpoint monitoring client.
Kerjakan sampai route, OpenAPI, dan feature test inti lengkap.
```
