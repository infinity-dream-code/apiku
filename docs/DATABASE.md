# SELAMET — Skema Database

Rancangan tabel minimum + relasi, indeks, FK, dan unique constraint.

## Diagram relasi

```
users
  ├── emergency_contacts (user_id)
  ├── user_locations (user_id)          # histori / last known
  ├── device_tokens (user_id)
  ├── safety_confirmations (user_id, earthquake_event_id?)
  ├── sos_reports (user_id, earthquake_event_id?)
  ├── check_ins (user_id)               # check-in harian wellness
  └── community_memberships (user_id)

communities
  ├── community_roster_entries (nik warga)
  ├── community_memberships
  └── community_join_requests           # antrean ACC pengelola

earthquake_events
  ├── earthquake_notifications (earthquake_event_id, user_id)
  ├── earthquake_observations (multi-sumber BMKG)
  ├── safety_confirmations
  └── sos_reports
```

## Tabel

### 1. `users`

Perluasan dari migration Laravel default.

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| name | VARCHAR(100) | |
| phone | VARCHAR(20) UNIQUE | login (tanpa email) |
| nik | VARCHAR(16) NULL UNIQUE | untuk mode komunitas |
| password | VARCHAR(255) | hashed |
| remember_token | VARCHAR(100) NULL | |
| last_known_latitude | DECIMAL(10,7) NULL | denormalisasi untuk matching cepat |
| last_known_longitude | DECIMAL(10,7) NULL | |
| last_location_at | TIMESTAMP NULL | |
| last_location_accuracy_m | DECIMAL(8,2) NULL | meter |
| is_active | BOOLEAN DEFAULT true | |
| check_in_enabled | BOOLEAN DEFAULT true | absen harian per user |
| phone_verified_at | TIMESTAMP NULL | OTP register |
| created_at / updated_at | TIMESTAMP | |

Indeks: `(last_known_latitude, last_known_longitude)`, `last_location_at`.

### 2. `emergency_contacts`

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| user_id | FK → users CASCADE | pemilik |
| name | VARCHAR(100) | |
| phone | VARCHAR(20) | WhatsApp target Fonnte |
| relationship | VARCHAR(50) NULL | keluarga, teman, dll. |
| is_primary | BOOLEAN DEFAULT false | |
| notify_on_sos | BOOLEAN DEFAULT true | |
| notify_on_need_help | BOOLEAN DEFAULT true | |
| created_at / updated_at | TIMESTAMP | |

Constraint: UNIQUE `(user_id, phone)`.

### 3. `user_locations`

Histori lokasi (opsional untuk audit; matching utama pakai kolom di `users`).

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| user_id | FK → users CASCADE | |
| latitude | DECIMAL(10,7) | |
| longitude | DECIMAL(10,7) | |
| accuracy_m | DECIMAL(8,2) NULL | |
| recorded_at | TIMESTAMP | waktu GPS di device |
| source | VARCHAR(30) DEFAULT 'app' | |
| created_at / updated_at | TIMESTAMP | |

Indeks: `(user_id, recorded_at)`.

### 4. `earthquake_events`

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| fingerprint | CHAR(64) UNIQUE | sha256 dedupe |
| bmkg_datetime | TIMESTAMP | dari `DateTime` UTC |
| latitude | DECIMAL(10,7) | dari Coordinates |
| longitude | DECIMAL(10,7) | |
| magnitude | DECIMAL(4,2) | |
| depth_km | DECIMAL(8,2) | parse dari `Kedalaman` |
| region | VARCHAR(255) | `Wilayah` |
| potency | VARCHAR(255) NULL | `Potensi` |
| felt | TEXT NULL | `Dirasakan` mentah |
| shakemap_file | VARCHAR(255) NULL | nama file |
| shakemap_url | VARCHAR(500) NULL | URL penuh static.bmkg.go.id |
| source_feed | VARCHAR(30) | primary source key (multi-sumber) |
| alert_status | VARCHAR(30) | preliminary / confirmed / updated / uncertain |
| primary_source_key | VARCHAR(40) NULL | sumber parameter utama |
| data_quality | VARCHAR(30) NULL | kualitas parameter terpilih |
| official_event_ids | JSON NULL | ID resmi lintas sumber |
| narrative | TEXT NULL | deskripsi/headline diseminasi |
| parameter_variants | JSON NULL | variasi parameter per sumber |
| is_stale | BOOLEAN | true jika seluruh API gagal / data lama |
| notified_at | TIMESTAMP NULL | mencegah notifikasi ganda |
| parameters_updated_at | TIMESTAMP NULL | pembaruan magnitudo/lokasi/dll |
| raw_payload | JSON NULL | payload sumber primary (audit) |
| first_seen_at | TIMESTAMP | pertama kali masuk sistem |
| last_updated_at | TIMESTAMP | update info BMKG |
| created_at / updated_at | TIMESTAMP | |

Indeks: `bmkg_datetime`, `(latitude, longitude)`, `magnitude`, `alert_status`.

Observasi mentah per endpoint disimpan di `earthquake_observations` (raw_payload utuh). Rekonsiliasi mencocokkan official ID dulu, lalu spatiotemporal + toleransi magnitudo.

### 4b. `earthquake_observations`

Rekaman per sumber (InaTEWS / Open Data). Satu event boleh punya banyak observation; sumber tidak saling menimpa.

### 4c. `earthquake_source_health`

Status kesehatan tiap endpoint: last success/failure, latency, event count, duplicates, unmatched.

### 5. `earthquake_notifications`

Mencegah notifikasi berulang per user per kejadian.

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| earthquake_event_id | FK → earthquake_events CASCADE | |
| user_id | FK → users CASCADE | |
| device_token_id | FK → device_tokens NULL SET NULL | |
| notification_type | VARCHAR(40) | `earthquake_alert` |
| match_type | VARCHAR(40) | `felt_region` / `epicenter_proximity` |
| distance_km | DECIMAL(8,2) NULL | |
| title | VARCHAR(150) | |
| body | TEXT | |
| payload | JSON NULL | data FCM |
| status | VARCHAR(20) | pending / sent / failed / skipped_duplicate |
| provider_message_id | VARCHAR(100) NULL | |
| error_message | TEXT NULL | |
| sent_at | TIMESTAMP NULL | |
| created_at / updated_at | TIMESTAMP | |

Constraint: UNIQUE `(earthquake_event_id, user_id, notification_type)`.

### 6. `safety_confirmations`

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| user_id | FK → users CASCADE | |
| earthquake_event_id | FK → earthquake_events NULL SET NULL | boleh null jika konfirmasi umum |
| status | ENUM/VARCHAR | `BELUM_MERESPONS`, `AMAN`, `BUTUH_BANTUAN` |
| latitude | DECIMAL(10,7) NULL | lokasi saat konfirmasi |
| longitude | DECIMAL(10,7) NULL | |
| note | TEXT NULL | |
| responded_at | TIMESTAMP NULL | null jika belum merespons |
| emergency_notified_at | TIMESTAMP NULL | jika BUTUH_BANTUAN |
| no_response_notified_at | TIMESTAMP NULL | WA otomatis setelah timeout 6 jam |
| created_at / updated_at | TIMESTAMP | |

Constraint: UNIQUE `(user_id, earthquake_event_id)` — satu status aktif per kejadian.

Catatan produk: status `BELUM_MERESPONS` **bukan** bukti kecelakaan.

### 6b. `check_ins`

Check-in harian wellness.

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| user_id | FK → users CASCADE | |
| question | VARCHAR | contoh: Apakah kamu aman hari ini? |
| status | VARCHAR(30) | `PENDING`, `YA`, `TIDAK`, `SKIPPED` (user matikan check-in) |
| sent_at | TIMESTAMP NULL | waktu notifikasi dikirim |
| warned_at | TIMESTAMP NULL | pengingat setelah 36 jam |
| responded_at | TIMESTAMP NULL | |
| emergency_notified_at | TIMESTAMP NULL | WA kontak (timeout / TIDAK) |
| check_in_date | DATE | tanggal lokal check-in |
| created_at / updated_at | TIMESTAMP | |

Constraint: UNIQUE `(user_id, check_in_date)`.

### 6c. `communities` (mode komunitas)

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| code | VARCHAR(80) UNIQUE | mis. `INA-2026-SUKAJADI-PASTEUR-RT05` |
| name | VARCHAR(150) | |
| type | VARCHAR(30) | `rt`, `rw`, `desa`, `instansi`, `other` |
| province / regency / district / village | VARCHAR NULL | wilayah |
| rw / rt | VARCHAR NULL | |
| address_text | VARCHAR NULL | |
| owner_user_id | FK → users | pengelola |
| is_active | BOOLEAN | |

### 6d. `community_roster_entries`

Daftar NIK yang diunggah pengelola (manual/CSV). Status: `listed` / `linked` / `removed`. UNIQUE `(community_id, nik)`.

### 6e. `community_memberships`

Anggota aktif. Role: `owner` / `admin` / `member`. Status: `active` / `pending` / `left` / `removed`.

### 6f. `community_join_requests`

Antrean jika NIK belum di roster. Status: `pending` / `approved` / `rejected`. Password disimpan hashed sampai di-ACC (lalu akun user dibuat).

### 7. `sos_reports`

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| user_id | FK → users CASCADE | |
| earthquake_event_id | FK → earthquake_events NULL SET NULL | |
| trigger_type | VARCHAR(40) | `manual`, `safety_need_help`, `auto` (jika nanti) |
| status | VARCHAR(20) | `received`, `notifying`, `notified`, `failed`, `closed` |
| latitude | DECIMAL(10,7) | |
| longitude | DECIMAL(10,7) | |
| location_accuracy_m | DECIMAL(8,2) NULL | |
| location_updated_at | TIMESTAMP NULL | |
| message | TEXT NULL | |
| reported_at | TIMESTAMP | waktu laporan dari device |
| created_at / updated_at | TIMESTAMP | |

Indeks: `(user_id, reported_at)`, `status`.

### 8. `device_tokens`

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| user_id | FK → users CASCADE | |
| token | VARCHAR(512) | FCM registration token |
| platform | VARCHAR(20) DEFAULT 'android' | |
| device_name | VARCHAR(100) NULL | |
| app_version | VARCHAR(30) NULL | |
| is_active | BOOLEAN DEFAULT true | false jika token invalid |
| last_used_at | TIMESTAMP NULL | |
| invalidated_at | TIMESTAMP NULL | |
| created_at / updated_at | TIMESTAMP | |

Constraint: UNIQUE `(token)`. Indeks: `(user_id, is_active)`.

### 9. `emergency_notification_logs`

Audit pengiriman WhatsApp Fonnte (SOS / BUTUH_BANTUAN / check-in / timeout).

| Kolom | Tipe | Keterangan |
|-------|------|------------|
| id | BIGINT PK | |
| user_id | FK → users CASCADE | |
| emergency_contact_id | FK → emergency_contacts NULL SET NULL | |
| sos_report_id | FK → sos_reports NULL SET NULL | |
| safety_confirmation_id | FK → safety_confirmations NULL SET NULL | |
| check_in_id | FK → check_ins NULL SET NULL | |
| channel | VARCHAR(20) DEFAULT 'fonnte' | |
| target_phone | VARCHAR(20) | tersimpan untuk audit |
| message | TEXT | |
| status | VARCHAR(20) | pending / sent / failed |
| provider_response | JSON NULL | |
| attempts | INT DEFAULT 0 | |
| sent_at | TIMESTAMP NULL | |
| created_at / updated_at | TIMESTAMP | |

## Relasi Eloquent (rencana)

| Model | Relasi |
|-------|--------|
| User | hasMany EmergencyContact, UserLocation, DeviceToken, SafetyConfirmation, SosReport, EarthquakeNotification |
| EarthquakeEvent | hasMany EarthquakeNotification, SafetyConfirmation, SosReport |
| SosReport | belongsTo User, EarthquakeEvent; hasMany EmergencyNotificationLog |
| DeviceToken | belongsTo User |
| EmergencyContact | belongsTo User |

## Kebijakan privasi data

- Nomor telepon & koordinat: hanya pemilik (atau admin internal nanti).
- `raw_payload` BMKG boleh disimpan; tidak berisi PII pengguna.
- Soft-delete opsional untuk SOS / kontak (fase berikutnya jika diperlukan).
