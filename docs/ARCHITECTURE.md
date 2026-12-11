# SELAMET — Arsitektur Backend Laravel

Dokumen ini merangkum desain arsitektur tahap 1. Implementasi kode dilakukan bertahap.

## Ringkasan

SELAMET adalah backend pusat untuk aplikasi Flutter. Backend **tidak** membiarkan setiap perangkat memanggil BMKG. Semua polling BMKG, deduplikasi, pencocokan lokasi, FCM, dan pemberitahuan kontak darurat (Fonnte/WhatsApp) dijalankan di server.

```
┌─────────────┐     HTTPS/REST      ┌──────────────────────────────┐
│  Flutter    │ ◄─────────────────► │  Laravel API (Sanctum)        │
│  (Android)  │                     │  Controllers → Services       │
└─────────────┘                     └──────────────┬───────────────┘
                                                   │
                     ┌─────────────────────────────┼─────────────────────────────┐
                     │                             │                             │
                     ▼                             ▼                             ▼
              ┌─────────────┐              ┌─────────────┐               ┌─────────────┐
              │  MySQL/     │              │  Queue      │               │  Scheduler  │
              │  MariaDB    │              │  (jobs)     │               │  (cron)     │
              └─────────────┘              └──────┬──────┘               └──────┬──────┘
                                                  │                             │
                                    ┌─────────────┼─────────────┐               │
                                    ▼             ▼             ▼               ▼
                                 ┌─────┐    ┌─────────┐   ┌─────────┐   ┌─────────────┐
                                 │ FCM │    │ Fonnte  │   │ Logging │   │ BMKG HTTP   │
                                 └─────┘    │ WhatsApp│   └─────────┘   │ Client      │
                                            └─────────┘                 └─────────────┘
```

## Stack

| Komponen | Pilihan |
|----------|---------|
| Framework | Laravel 10 |
| Auth API | Laravel Sanctum (Bearer token) |
| HTTP client | Guzzle (sudah ada di project) |
| Queue | Database queue (awal), bisa diganti Redis nanti |
| Scheduler | `php artisan schedule:run` via cron / Laragon |
| Push | Firebase Cloud Messaging (HTTP v1) |
| Kontak darurat | Fonnte WhatsApp API (`https://api.fonnte.com/send`) |
| Sumber gempa | BMKG Data Terbuka (JSON) |

## Sumber data BMKG (terverifikasi)

Sumber resmi: [https://data.bmkg.go.id/gempabumi/](https://data.bmkg.go.id/gempabumi/)

| Feed | URL | Isi |
|------|-----|-----|
| Autogempa | `https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json` | 1 kejadian terbaru |
| M 5.0+ | `https://data.bmkg.go.id/DataMKG/TEWS/gempaterkini.json` | 15 kejadian |
| Dirasakan | `https://data.bmkg.go.id/DataMKG/TEWS/gempadirasakan.json` | 15 kejadian + MMI |

Batas akses BMKG: **60 request/menit/IP**. Attribution wajib: BMKG.

### Format respons (contoh nyata `autogempa.json`)

```json
{
  "Infogempa": {
    "gempa": {
      "Tanggal": "10 Des 2026",
      "Jam": "17:53:29 WIB",
      "DateTime": "2026-12-10T10:53:29+00:00",
      "Coordinates": "-8.54,116.04",
      "Lintang": "8.54 LS",
      "Bujur": "116.04 BT",
      "Magnitude": "3.6",
      "Kedalaman": "7 km",
      "Wilayah": "Pusat gempa berada di laut 19 km barat laut Lombok Barat",
      "Potensi": "Gempa ini dirasakan untuk diteruskan pada masyarakat",
      "Dirasakan": "III Kota Mataram , III Kab. Lombok Barat, II Kab. Lombok Tengah",
      "Shakemap": "20261210175329.mmi.jpg"
    }
  }
}
```

Catatan penting:

- BMKG **tidak** menyediakan ID kejadian stabil di feed JSON publik.
- Deduplikasi memakai **fingerprint** dari `DateTime` + koordinat + magnitude + kedalaman.
- Pembaruan pada kejadian yang sama (mis. `Dirasakan` berubah) → **update** baris yang sama, bukan insert baru.
- Respons gagal / kosong / non-JSON **bukan** kejadian gempa.

## Alur polling gempa

```
Scheduler (interval konfigurabel, default ~60s)
  → Job: FetchBmkgEarthquakesJob
    → BmkgEarthquakeClient (timeout + retry terbatas)
      → sukses? normalisasi & validasi
        → EarthquakeDeduplicator (fingerprint)
          → insert / update earthquake_events
            → jika kejadian baru ATAU update material → DispatchAffectedUsersJob
              → LocationMatcherService (hanya user relevan)
                → SendEarthquakeFcmJob (per batch / per user)
                  → catat earthquake_notifications (unique per user+event+type)
```

Aturan:

- Hanya backend yang memanggil BMKG.
- Timeout HTTP terkontrol (mis. 10s), retry terbatas (mis. 2x dengan backoff).
- Jika BMKG down → log warning, jangan buat event palsu, jangan kirim notifikasi.
- Notifikasi duplikat dicegah lewat unique constraint + status di `earthquake_notifications`.

## Pencocokan lokasi

Prioritas sinyal:

1. Jika `Dirasakan` berisi wilayah + MMI → cocokkan nama wilayah pengguna (jika tersedia) **atau** gunakan radius estimasi berdasarkan MMI terdekat + jarak episentrum.
2. Jika hanya episentrum → hitung jarak Haversine; kirim notifikasi hanya jika jarak ≤ radius konfigurasi (mis. 150–300 km tergantung magnitude).
3. Lokasi basi diabaikan: `last_location_at` lebih lama dari `LOCATION_MAX_AGE_HOURS` (default 24 jam) atau null → tidak di-match.
4. Payload notifikasi membedakan:
   - `match_type: felt_region` → ada indikasi wilayah terdampak
   - `match_type: epicenter_proximity` → **estimasi kedekatan**, bukan kepastian bahaya

Jangan broadcast ke seluruh user.

## Notifikasi

### FCM (ke pengguna aplikasi)

- Token disimpan di `device_tokens`.
- Token invalid (UNREGISTERED / INVALID) → soft-delete / nonaktifkan.
- Antrian pengiriman + status: `pending`, `sent`, `failed`, `skipped_duplicate`.

### Fonnte (ke kontak darurat)

- Digunakan saat SOS atau status `BUTUH_BANTUAN`.
- Endpoint: `POST https://api.fonnte.com/send`
- Header: `Authorization: {FONNTE_TOKEN}` (tanpa Bearer).
- Token disimpan di `.env`, **bukan** di repository.
- Gagal kirim → queue + retry; status dicatat.

## Struktur folder yang akan dipakai

```
app/
├── Console/Commands/          # PollBmkgEarthquakesCommand (opsional, dipanggil scheduler)
├── Http/
│   ├── Controllers/Api/       # Auth, Location, Earthquake, DeviceToken, Safety, Sos, EmergencyContact
│   ├── Requests/              # Form Request validation
│   ├── Resources/             # JSON API Resources
│   └── Middleware/            # Rate limit khusus SOS, dll.
├── Jobs/
│   ├── FetchBmkgEarthquakesJob
│   ├── MatchUsersForEarthquakeJob
│   ├── SendEarthquakeFcmNotificationJob
│   ├── NotifyEmergencyContactsJob
│   └── SendFonnteMessageJob
├── Models/
├── Services/
│   ├── Bmkg/
│   │   ├── BmkgEarthquakeClient.php
│   │   ├── BmkgEarthquakeNormalizer.php
│   │   └── EarthquakeDeduplicator.php
│   ├── Location/
│   │   ├── Haversine.php
│   │   └── LocationMatcherService.php
│   ├── Notification/
│   │   ├── FcmService.php
│   │   └── FonnteService.php
│   ├── Safety/
│   │   └── SafetyConfirmationService.php
│   └── Sos/
│       └── SosReportService.php
config/
├── bmkg.php                   # URL feed, interval, timeout, radius
├── fcm.php                    # kredensial FCM
└── fonnte.php                 # base URL, token, country code
docs/
├── ARCHITECTURE.md
├── DATABASE.md
└── API.md
```

## Keamanan (ringkas)

- Semua endpoint privat memakai `auth:sanctum`.
- Rate limiting global + lebih ketat pada SOS & login.
- Validasi ketat latitude/longitude, phone, enum status.
- Data lokasi & nomor telepon: akses hanya pemilik resource.
- HTTPS di production.
- Logging channel khusus: `bmkg`, `fcm`, `sos`, `fonnte`.

## Konfigurasi lingkungan (rencana `.env`)

```env
BMKG_POLL_INTERVAL_SECONDS=60
BMKG_HTTP_TIMEOUT=10
BMKG_HTTP_RETRY=2
BMKG_PROXIMITY_RADIUS_KM=200

FONNTE_TOKEN=
FONNTE_COUNTRY_CODE=62

FCM_PROJECT_ID=
FCM_CREDENTIALS_PATH=
```

## Urutan implementasi berikutnya

1. ~~Arsitektur~~ (dokumen ini)
2. Skema database (`docs/DATABASE.md`)
3. Dokumentasi API Flutter (`docs/API.md`)
4. Migrasi + model
5. Auth Sanctum
6. Integrasi BMKG + scheduler + deduplikasi
7. Location matching
8. FCM
9. Safety confirmation
10. SOS + Fonnte
11. Pengujian & simulasi gempa

**Tahap ini belum mengimplementasikan kode fitur.** Setelah Anda setuju dengan arsitektur & skema DB, langkah berikutnya: migrasi database + auth.
