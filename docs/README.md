# Dokumentasi SELAMET Backend

**Mulai dari sini (overview proyek untuk manusia & AI):** [`../README.md`](../README.md)

| Dokumen | Isi |
|---------|-----|
| [../README.md](../README.md) | Penjelasan proyek lengkap: tujuan, alur, endpoint, env, keamanan, invarians AI |
| [ARCHITECTURE.md](./ARCHITECTURE.md) | Arsitektur, alur BMKG, FCM, Fonnte, struktur folder |
| [DATABASE.md](./DATABASE.md) | Skema tabel, relasi, indeks, fingerprint dedupe |
| **[API.md](./API.md)** | **Dokumentasi endpoint REST untuk Flutter** (method, auth, validasi, contoh JSON) |
| **Swagger UI** | Buka di browser: [`/api/v1/docs`](http://127.0.0.1:8000/api/v1/docs) |

## Status pengerjaan

1. ✅ Verifikasi API BMKG resmi
2. ✅ Rancangan arsitektur
3. ✅ Rancangan database
4. ✅ Dokumentasi API draft v1
5. ✅ Migrasi + model + autentikasi Sanctum
6. ✅ Integrasi BMKG polling (client, normalizer, dedupe, scheduler, API gempa)
7. ✅ Location matching + FCM (API lokasi/token, matcher, jobs notifikasi)
8. ✅ Safety + SOS + kontak darurat + Fonnte
9. ✅ Check-in harian (YA/TIDAK) + eskalasi 36 jam warning / +6 jam WA kontak
10. ✅ Hardening dasar (demo aman, throttle, token expiry, active user)
11. ⏳ FCM credentials production

Perintah berguna:
- `php artisan bmkg:poll --sync`
- `php artisan selamet:simulate-match --sync`
- `php artisan queue:work`
- `php artisan schedule:work`

FCM: set `FCM_ENABLED=true`, `FCM_PROJECT_ID`, dan file service account di `FCM_CREDENTIALS_PATH`.
