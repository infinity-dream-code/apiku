# SELAMET — Dokumentasi API (Flutter)

## Docs interaktif (Swagger UI)

Setelah `php artisan serve`:

```
http://127.0.0.1:8000/api/v1/docs
```

OpenAPI JSON:

```
http://127.0.0.1:8000/api/v1/docs/openapi.json
```

Via Laragon (sesuaikan virtual host), contoh:

```
http://api.test/api/v1/docs
```

Base URL API:

```
http://127.0.0.1:8000/api/v1
```

Semua response sukses/gagal memakai envelope JSON konsisten.

## Konvensi

### Header

| Header | Nilai |
|--------|-------|
| `Accept` | `application/json` |
| `Content-Type` | `application/json` |
| `Authorization` | `Bearer {token}` (endpoint terproteksi) |

### Envelope sukses

```json
{
  "success": true,
  "message": "OK",
  "data": {}
}
```

### Envelope error

```json
{
  "success": false,
  "message": "Pesan singkat",
  "errors": {
    "field": ["Detail validasi"]
  }
}
```

### Kode HTTP

| Kode | Arti |
|------|------|
| 200 | Sukses |
| 201 | Resource dibuat |
| 401 | Belum login / token invalid |
| 403 | Tidak berhak mengakses resource |
| 404 | Tidak ditemukan |
| 422 | Validasi gagal |
| 429 | Rate limit |
| 500 | Error server |

### Autentikasi

Laravel Sanctum. Setelah login/register, simpan `token` di secure storage Flutter. Sertakan di setiap request privat.

---

## 1. Auth

Login/register memakai **nomor HP** (tanpa email). OTP dikirim via WhatsApp (Fonnte).

### Alur register (benar)

1. User isi form → `POST /auth/register` (nama, HP, password)
2. Server buat akun + **kirim OTP ke WA** (belum kasih token akses)
3. User masukkan 6 digit → `POST /auth/otp/verify`
4. Server aktifkan HP + kembalikan `access_token` (baru boleh pakai app)

Resend OTP: `POST /auth/otp/send` `{ "phone", "purpose": "register" }`

### 1.0 OTP

#### Kirim / resend OTP

`POST /auth/otp/send`  
Auth: tidak · throttle

```json
{
  "phone": "085777433886",
  "purpose": "register"
}
```

`purpose`: `register` | `emergency_contact` | `login`

#### Verifikasi OTP

`POST /auth/otp/verify`

```json
{
  "phone": "085777433886",
  "code": "123456",
  "purpose": "register"
}
```

**Response 200 (register):** `access_token` + data user (akun aktif).  
Untuk `emergency_contact`: dapat `verification_token` untuk `POST /emergency-contacts`.

### 1.1 Registrasi

`POST /auth/register`  
Auth: tidak

**Body**

```json
{
  "name": "Budi Santoso",
  "phone": "081234567890",
  "password": "Password123!",
  "password_confirmation": "Password123!"
}
```

**Validasi**

| Field | Aturan |
|-------|--------|
| name | required, string, max:100 |
| phone | required, angka saja, diawali `08`/`62`, panjang 10–18, unique:users |
| password | required, min:8, confirmed |

Jika OTP wajib: response `token: null`, `otp_sent: true` — lanjut verifikasi OTP.

**Response 201**

```json
{
  "success": true,
  "message": "Registrasi berhasil",
  "data": {
    "user": {
      "id": 1,
      "name": "Budi Santoso",
      "phone": "081234567890"
    },
    "token": "1|xxxxxxxxxxxxxxxx"
  }
}
```

### 1.2 Login

`POST /auth/login`  
Auth: tidak  
Rate limit: ketat

**Body**

```json
{
  "phone": "081234567890",
  "password": "Password123!",
  "device_name": "Pixel 8"
}
```

**Response 200**

```json
{
  "success": true,
  "message": "Login berhasil",
  "data": {
    "user": {
      "id": 1,
      "name": "Budi Santoso",
      "phone": "081234567890"
    },
    "token": "2|yyyyyyyyyyyyyyyy"
  }
}
```

### 1.3 Profil

`GET /auth/me`  
Auth: Bearer

**Response 200**

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "id": 1,
    "name": "Budi Santoso",
    "phone": "081234567890",
    "last_known_latitude": -6.2000000,
    "last_known_longitude": 106.8166667,
    "last_location_at": "2026-12-10T10:00:00+00:00"
  }
}
```

### 1.4 Logout

`POST /auth/logout`  
Auth: Bearer

**Response 200**

```json
{
  "success": true,
  "message": "Logout berhasil",
  "data": null
}
```

### 1.5 Ganti password

`PUT /auth/password`  
Auth: Bearer

**Body**

```json
{
  "current_password": "passwordlama",
  "password": "passwordbaru123",
  "password_confirmation": "passwordbaru123"
}
```

| Field | Aturan |
|-------|--------|
| current_password | required |
| password | required, min 8, confirmed, berbeda dari current |
| password_confirmation | required |

Token perangkat lain dicabut; token yang dipakai request ini tetap aktif.

**Response 200** — `"Password berhasil diubah."`  
**422** — password lama salah / validasi gagal.

---

## 2. Lokasi pengguna

Flutter sebaiknya kirim lokasi secara berkala. Matching gempa **mengabaikan** user dengan `last_location_at` lebih lama dari `LOCATION_MAX_AGE_HOURS` (default **24 jam**) atau belum pernah update lokasi — supaya tidak alarm di lokasi lama.

### 2.1 Kirim / perbarui lokasi

`POST /locations`  
Auth: Bearer

**Body**

```json
{
  "latitude": -6.2000000,
  "longitude": 106.8166667,
  "accuracy_m": 12.5,
  "recorded_at": "2026-12-10T10:05:00+00:00"
}
```

**Validasi**

| Field | Aturan |
|-------|--------|
| latitude | required, numeric, between:-90,90 |
| longitude | required, numeric, between:-180,180 |
| accuracy_m | nullable, numeric, min:0 |
| recorded_at | nullable, date |

**Response 200**

```json
{
  "success": true,
  "message": "Lokasi diperbarui",
  "data": {
    "latitude": -6.2000000,
    "longitude": 106.8166667,
    "accuracy_m": 12.5,
    "recorded_at": "2026-12-10T10:05:00+00:00"
  }
}
```

### 2.2 Lokasi terakhir

`GET /locations/latest`  
Auth: Bearer

---

## 3. Gempa

Sumber data: BMKG. Aplikasi **tidak** memanggil BMKG langsung.

### 3.1 Gempa terbaru

`GET /earthquakes/latest`  
Auth: Bearer

**Response 200**

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "id": 42,
    "datetime": "2026-12-10T10:53:29+00:00",
    "latitude": -8.54,
    "longitude": 116.04,
    "magnitude": 3.6,
    "depth_km": 7.0,
    "region": "Pusat gempa berada di laut 19 km barat laut Lombok Barat",
    "potency": "Gempa ini dirasakan untuk diteruskan pada masyarakat",
    "felt": "III Kota Mataram , III Kab. Lombok Barat, II Kab. Lombok Tengah",
    "shakemap_url": "https://static.bmkg.go.id/20261210175329.mmi.jpg",
    "attribution": "BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)"
  }
}
```

Jika belum ada data:

```json
{
  "success": true,
  "message": "Belum ada data gempa",
  "data": null
}
```

### 3.2 Riwayat gempa

`GET /earthquakes?page=1&per_page=15&min_magnitude=3`  
Auth: Bearer

**Query**

| Param | Default | Keterangan |
|-------|---------|------------|
| page | 1 | |
| per_page | 15 | max 50 |
| min_magnitude | — | filter opsional |

**Response 200**

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "items": [
      {
        "id": 42,
        "datetime": "2026-12-10T10:53:29+00:00",
        "latitude": -8.54,
        "longitude": 116.04,
        "magnitude": 3.6,
        "depth_km": 7.0,
        "region": "Pusat gempa berada di laut 19 km barat laut Lombok Barat",
        "felt": "III Kota Mataram , III Kab. Lombok Barat, II Kab. Lombok Tengah",
        "shakemap_url": "https://static.bmkg.go.id/20261210175329.mmi.jpg"
      }
    ],
    "meta": {
      "current_page": 1,
      "per_page": 15,
      "total": 120,
      "last_page": 8
    },
    "attribution": "BMKG (Badan Meteorologi, Klimatologi, dan Geofisika)"
  }
}
```

### 3.3 Detail gempa

`GET /earthquakes/{id}`  
Auth: Bearer

---

## 4. Device token (FCM)

### 4.1 Daftarkan / perbarui token

`POST /device-tokens`  
Auth: Bearer

**Body**

```json
{
  "token": "fcm_registration_token_here",
  "platform": "android",
  "device_name": "Pixel 8",
  "app_version": "1.0.0"
}
```

**Validasi**

| Field | Aturan |
|-------|--------|
| token | required, string, max:512 |
| platform | required, in:android,ios |
| device_name | nullable, string, max:100 |
| app_version | nullable, string, max:30 |

**Response 200**

```json
{
  "success": true,
  "message": "Token perangkat disimpan",
  "data": {
    "id": 5,
    "platform": "android",
    "is_active": true
  }
}
```

### 4.2 Hapus token (logout device)

`DELETE /device-tokens`  
Auth: Bearer

**Body**

```json
{
  "token": "fcm_registration_token_here"
}
```

---

## 5. Konfirmasi keselamatan

Status yang didukung:

| Status | Arti |
|--------|------|
| `BELUM_MERESPONS` | Default sistem; bukan bukti kecelakaan |
| `AMAN` | Pengguna mengonfirmasi aman |
| `BUTUH_BANTUAN` | Picu pemberitahuan kontak darurat |

**Timeout 6 jam (konfigurasi `SAFETY_NO_RESPONSE_HOURS`):**  
Jika tetap `BELUM_MERESPONS` selama 6 jam setelah alert gempa, backend otomatis mengirim WhatsApp ke kontak darurat (`notify_on_need_help`). Pesan menjelaskan ini **bukan bukti kecelakaan**, hanya belum ada respons. Flutter sebaiknya menampilkan peringatan ini di UI konfirmasi keselamatan. Payload FCM menyertakan `safety_timeout_hours` dan `safety_timeout_note`.

### 5.1 Kirim konfirmasi

`POST /safety-confirmations`  
Auth: Bearer

**Body**

```json
{
  "earthquake_event_id": 42,
  "status": "AMAN",
  "latitude": -6.2000000,
  "longitude": 106.8166667,
  "note": null
}
```

**Validasi**

| Field | Aturan |
|-------|--------|
| earthquake_event_id | required, exists:earthquake_events,id |
| status | required, in:AMAN,BUTUH_BANTUAN |
| latitude | nullable, numeric, between:-90,90 |
| longitude | nullable, numeric, between:-180,180 |
| note | nullable, string, max:1000 |

**Response 200**

```json
{
  "success": true,
  "message": "Konfirmasi keselamatan tersimpan",
  "data": {
    "id": 9,
    "earthquake_event_id": 42,
    "status": "AMAN",
    "responded_at": "2026-12-10T11:00:00+00:00",
    "emergency_notified_at": null
  }
}
```

Jika `BUTUH_BANTUAN`, `emergency_notified_at` diisi setelah job Fonnte berhasil dijadwalkan/terkirim (async).

### 5.2 Status konfirmasi untuk kejadian

`GET /safety-confirmations?earthquake_event_id=42`  
Auth: Bearer

**Response 200**

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "earthquake_event_id": 42,
    "status": "BELUM_MERESPONS",
    "responded_at": null
  }
}
```

---

## 5b. Check-in harian (wellness)

Notifikasi harian (default jam **08:00 WIB**) dengan pertanyaan, contoh: **Apakah kamu aman hari ini?**  
Pilihan: `YA` / `TIDAK`.

Alur jika belum dijawab:
1. **36 jam** belum jawab → notifikasi pengingat ke HP user
2. **6 jam lagi** setelah pengingat masih belum jawab → WhatsApp ke kontak darurat + lokasi
3. Jawab `TIDAK` → langsung WhatsApp ke kontak darurat + lokasi

Tidak merespons **bukan** bukti kecelakaan. Bahasa WA ke keluarga dibuat sederhana (bukan istilah teknis).

### 5b.0 Pengaturan check-in (per user)

User bisa mematikan absen harian tanpa mematikan fitur global server.

`GET /check-ins/settings`  
`PUT /check-ins/settings`  
Auth: Bearer

**Body PUT**

```json
{ "enabled": false }
```

| Field | Aturan |
|-------|--------|
| enabled | required, boolean |

Saat `enabled=false`: pending check-in ditandai `SKIPPED`, FCM/WA absen harian tidak dikirim lagi untuk user itu. Field juga ada di `GET /auth/me` → `check_in_enabled`.

### 5b.1 Check-in pending

`GET /check-ins/pending`  
Auth: Bearer

**Response 200 (ada pending)**

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "id": 12,
    "question": "Apakah kamu aman hari ini?",
    "status": "PENDING",
    "options": ["YA", "TIDAK"],
    "check_in_date": "2026-12-10",
    "sent_at": "2026-12-10T01:00:00+00:00",
    "warned_at": null,
    "responded_at": null,
    "warning_after_hours": 36,
    "emergency_after_warning_hours": 6,
    "note": "Tidak merespons bukan bukti kecelakaan. Setelah peringatan, kontak darurat dapat diberi tahu."
  }
}
```

Jika tidak ada: `"data": null`.

### 5b.2 Jawab check-in

`POST /check-ins/{id}/respond`  
Auth: Bearer

**Body**

```json
{
  "answer": "YA",
  "latitude": -6.2,
  "longitude": 106.8166667
}
```

| Field | Aturan |
|-------|--------|
| answer | required, `YA` atau `TIDAK` |
| latitude | nullable, between -90..90 |
| longitude | nullable, between -180..180 |

**Response 200**

```json
{
  "success": true,
  "message": "Check-in tersimpan. Terima kasih.",
  "data": {
    "id": 12,
    "status": "YA",
    "responded_at": "2026-12-10T02:15:00+00:00"
  }
}
```

Payload FCM: `type=check_in_prompt` atau `check_in_warning`, berisi `check_in_id`, `question`, `options=YA,TIDAK`.

---

## 5c. Mode komunitas (RT / desa / instansi)

Pengelola (ketua RT dll.) membuat komunitas + roster NIK. Warga daftar dengan kode komunitas.

### 5c.1 Buat komunitas (pengelola, auth)

`POST /communities`

```json
{
  "name": "RT 05 Melati",
  "type": "rt",
  "district": "Sukajadi",
  "village": "Pasteur",
  "rt": "05",
  "rw": "02",
  "roster": [
    { "nik": "3201010101010001", "name": "Budi" }
  ]
}
```

Response berisi `code` (contoh `INA-2026-SUKAJADI-PASTEUR-RT05`).

### 5c.2 Import roster

`POST /communities/{id}/roster` — JSON `{ "roster": [{ "nik": "..." }] }` atau multipart `file`:

- Format: **CSV, TXT, Excel (.xlsx/.xls), PDF**
- Isi minimal: **NIK saja** (16 digit)
- Header opsional / fleksibel: `nik`, `NIK KTP`, `Nomor Induk Kependudukan`, dll.
- Tanpa header juga boleh (satu NIK per baris)
- PDF: sistem mengekstrak pola 16 digit dari teks

### 5c.3 Warga: preview + register (publik)

`POST /communities/preview-join` `{ "code", "nik" }` → `nik_listed` true/false  

`POST /communities/register` `{ code, nik, name, phone, password, password_confirmation }`  
- listed → 201 + OTP/token  
- tidak listed → 202 `pending_approval` (belum bisa login)

`POST /communities/join` (auth) `{ code, nik }` — akun yang sudah login bergabung tanpa buat user baru  
- listed → 200 `joined`  
- tidak listed → 202 `pending_approval` (pakai data akun yang ada)

### 5c.4 Approve / reject

`GET /communities/{id}/join-requests`  
`POST /communities/{id}/join-requests/{requestId}/approve`  
`POST /communities/{id}/join-requests/{requestId}/reject` `{ "reason"? }`

### 5c.5 Papan pantauan gempa

`GET /communities/{id}/safety-board?earthquake_event_id=`  
Ringkasan + daftar warga (BUTUH_BANTUAN di atas). BELUM_MERESPONS ≠ bukti kecelakaan.

### 5c.6 WA ke pengelola komunitas

Saat warga SOS / BUTUH_BANTUAN / check-in TIDAK (dll.), sistem mengirim WA ke **kontak darurat** dan **pengelola (owner/admin) komunitas** tempat warga terdaftar.

Jika nomor RT sudah sama dengan kontak darurat (08… / 62… dianggap sama), **hanya dikirim sekali**.  
Saklar: `COMMUNITY_NOTIFY_MANAGERS_ON_ALERT` (default `true`).

---

## 5d. Mode demo (simulasi gempa dekat user)

Untuk uji alur notifikasi / safety / SOS tanpa harus berada di lokasi gempa BMKG sungguhan.

Toggle: `DEMO_MODE_ENABLED=true` di `.env` (default **off**; di `production` selalu off).  
Demo hanya menotifikasi **user pemanggil**, bukan semua user di radius.

Alur Flutter / Swagger:
1. Login → pastikan lokasi ada (`POST /locations` atau isi lat/lon di body demo)
2. `POST /demo/earthquakes` (tombol “Simulasi gempa”)
3. Cek `GET /earthquakes/latest`, `GET /safety-confirmations`, notifikasi FCM (jika aktif)

### 5c.1 Status demo

`GET /demo/status`  
Auth: Bearer

**Response 200**

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "enabled": true,
    "modes": ["near_me", "clone_latest"],
    "defaults": {
      "magnitude": 5.0,
      "offset_km": 15,
      "depth_km": 10
    },
    "note": "Mode demo hanya untuk uji...",
    "user_has_location": true
  }
}
```

### 5c.2 Simulasi gempa

`POST /demo/earthquakes`  
Auth: Bearer  
Rate limit: 10 / menit

**Body (semua opsional)**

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
| magnitude | 1–10 (default dari env) |
| offset_km | 0–300 — jarak episentrum demo dari user |
| depth_km | 1–700 |
| latitude / longitude | opsional; jika diisi, lokasi user ikut di-update |
| sync | default `true` — matching langsung (cocok untuk uji) |

- `near_me` — buat gempa sintetis dekat user (`source_feed=demo`)
- `clone_latest` — salin metadata gempa BMKG non-demo terbaru, tapi episentrum dipindah dekat user

**Response 201**

```json
{
  "success": true,
  "message": "Gempa demo berhasil dibuat",
  "data": {
    "mode": "near_me",
    "demo": true,
    "earthquake": { "id": 99, "magnitude": 5.2, "source_feed": "demo", "...": "..." },
    "hint": "Gempa demo sudah dibuat dekat lokasi Anda..."
  }
}
```

CLI alternatif: `php artisan selamet:demo-earthquake {user_id} --mode=near_me --magnitude=5.0 --offset_km=15`

---

## 6. SOS

Endpoint dilindungi rate limiting ekstra.

### 6.1 Kirim laporan SOS

`POST /sos`  
Auth: Bearer  
Rate limit: mis. 5 request / menit / user

**Body**

```json
{
  "trigger_type": "manual",
  "latitude": -6.2000000,
  "longitude": 106.8166667,
  "location_accuracy_m": 15.0,
  "location_updated_at": "2026-12-10T11:05:00+00:00",
  "earthquake_event_id": 42,
  "message": "Terjebak di dalam gedung"
}
```

**Validasi**

| Field | Aturan |
|-------|--------|
| trigger_type | required, in:manual,safety_need_help,auto |
| latitude | required, numeric, between:-90,90 |
| longitude | required, numeric, between:-180,180 |
| location_accuracy_m | nullable, numeric, min:0 |
| location_updated_at | nullable, date |
| earthquake_event_id | nullable, exists:earthquake_events,id |
| message | nullable, string, max:1000 |

**Response 201**

```json
{
  "success": true,
  "message": "Laporan SOS diterima. Pemberitahuan kontak darurat sedang diproses.",
  "data": {
    "id": 3,
    "status": "notifying",
    "reported_at": "2026-12-10T11:05:01+00:00",
    "latitude": -6.2000000,
    "longitude": 106.8166667,
    "earthquake_event_id": 42
  }
}
```

Alur server setelah terima:

1. Simpan `sos_reports`
2. Dispatch `NotifyEmergencyContactsJob`
3. Kirim via Fonnte (queue + retry jika gagal)
4. Catat status di `emergency_notification_logs`

### 6.2 Status laporan SOS

`GET /sos/{id}`  
Auth: Bearer (hanya pemilik)

**Response 200**

```json
{
  "success": true,
  "message": "OK",
  "data": {
    "id": 3,
    "status": "notified",
    "trigger_type": "manual",
    "reported_at": "2026-12-10T11:05:01+00:00",
    "latitude": -6.2000000,
    "longitude": 106.8166667,
    "location_accuracy_m": 15.0,
    "earthquake_event_id": 42,
    "emergency_notifications": [
      {
        "contact_name": "Ibu Sari",
        "channel": "fonnte",
        "status": "sent",
        "sent_at": "2026-12-10T11:05:05+00:00"
      }
    ]
  }
}
```

### 6.3 Riwayat SOS pengguna

`GET /sos`  
Auth: Bearer

---

## 7. Kontak darurat

### 7.1 Daftar kontak

`GET /emergency-contacts`  
Auth: Bearer

**Response 200**

```json
{
  "success": true,
  "message": "OK",
  "data": [
    {
      "id": 1,
      "name": "Ibu Sari",
      "phone": "081298765432",
      "relationship": "ibu",
      "is_primary": true,
      "notify_on_sos": true,
      "notify_on_need_help": true
    }
  ]
}
```

### 7.2 Tambah kontak

`POST /emergency-contacts`  
Auth: Bearer

Jika `OTP_REQUIRED_ON_EMERGENCY_CONTACT=true`: OTP `purpose=emergency_contact` ke nomor kontak dulu, lalu isi `verification_token`.

**Body**

```json
{
  "name": "Ibu Sari",
  "phone": "081298765432",
  "relationship": "ibu",
  "is_primary": true,
  "notify_on_sos": true,
  "notify_on_need_help": true,
  "verification_token": "dari_otp_verify"
}
```

**Validasi**

| Field | Aturan |
|-------|--------|
| name | required, string, max:100 |
| phone | required, angka saja, diawali `08`/`62`, panjang 10–18 |
| relationship | nullable, string, max:50 |
| is_primary | boolean |
| notify_on_sos | boolean |
| notify_on_need_help | boolean |
| verification_token | required jika OTP kontak wajib |

Unique per user: `(user_id, phone)`.

### 7.3 Perbarui kontak

`PUT /emergency-contacts/{id}`  
Auth: Bearer (pemilik)

### 7.4 Hapus kontak

`DELETE /emergency-contacts/{id}`  
Auth: Bearer (pemilik)

---

## 8. Payload FCM (referensi Flutter)

Backend mengirim data message (bukan hanya notification) agar Flutter bisa handle di foreground/background.

```json
{
  "notification": {
    "title": "Gempa terdeteksi",
    "body": "M3.6 dekat Lombok Barat. Ini estimasi kedekatan, bukan kepastian tingkat bahaya."
  },
  "data": {
    "type": "earthquake_alert",
    "earthquake_event_id": "42",
    "magnitude": "3.6",
    "region": "Pusat gempa berada di laut 19 km barat laut Lombok Barat",
    "match_type": "epicenter_proximity",
    "distance_km": "85.2",
    "datetime": "2026-12-10T10:53:29+00:00"
  }
}
```

`match_type`:

- `felt_region` — ada indikasi wilayah terdampak dari BMKG
- `epicenter_proximity` — hanya estimasi jarak ke episentrum

---

## 9. Ringkasan endpoint

| Method | URL | Auth |
|--------|-----|------|
| POST | `/auth/register` | Tidak |
| POST | `/auth/login` | Tidak |
| GET | `/auth/me` | Ya |
| POST | `/auth/logout` | Ya |
| PUT | `/auth/password` | Ya |
| POST | `/locations` | Ya |
| GET | `/locations/latest` | Ya |
| GET | `/earthquakes/latest` | Ya |
| GET | `/earthquakes` | Ya |
| GET | `/earthquakes/{id}` | Ya |
| GET | `/monitoring/earthquake-sources` | Ya |
| POST | `/device-tokens` | Ya |
| DELETE | `/device-tokens` | Ya |
| POST | `/safety-confirmations` | Ya |
| GET | `/safety-confirmations` | Ya |
| GET | `/check-ins/settings` | Ya |
| PUT | `/check-ins/settings` | Ya |
| GET | `/check-ins/pending` | Ya |
| POST | `/check-ins/{id}/respond` | Ya |
| POST | `/communities` | Ya |
| GET | `/communities/mine` | Ya |
| POST | `/communities/preview-join` | Tidak |
| POST | `/communities/register` | Tidak |
| GET/POST | `/communities/{id}/roster` | Ya (pengelola) |
| GET | `/communities/{id}/join-requests` | Ya (pengelola) |
| POST | `/communities/{id}/join-requests/{id}/approve\|reject` | Ya (pengelola) |
| GET | `/communities/{id}/safety-board` | Ya (pengelola) |
| POST | `/auth/otp/send` | Tidak |
| POST | `/auth/otp/verify` | Tidak |
| GET | `/demo/status` | Ya |
| POST | `/demo/earthquakes` | Ya + rate limit |
| POST | `/sos` | Ya + rate limit |
| GET | `/sos` | Ya |
| GET | `/sos/{id}` | Ya |
| GET | `/emergency-contacts` | Ya |
| POST | `/emergency-contacts` | Ya |
| PUT | `/emergency-contacts/{id}` | Ya |
| DELETE | `/emergency-contacts/{id}` | Ya |

Prefix penuh: `/api/v1/...`

Docs web (Swagger): `http://127.0.0.1:8000/api/v1/docs`

---

## 10. Status dokumen

| Bagian | Status |
|--------|--------|
| Kontrak API Markdown | v1.2 — termasuk check-in + mode demo gempa |
| Swagger UI `/api/v1/docs` | v1.2 — termasuk Demo / simulasi gempa |
| Implementasi endpoint | Sudah (24+ route `/api/v1/*`) |
| Collection Postman/Insomnia | Belum (opsional) |

Base URL lokal contoh: `http://127.0.0.1:8000/api/v1` atau via Laragon virtual host.

Perubahan breaking akan dinaikkan versi path (`/api/v2`) jika diperlukan.
