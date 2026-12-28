# JAGARA — Brief Produk

**JAGARA** = **Ja**ga Kesehatan dan Kebugaran **Ra**ga  
Mulai: **17 Desember 2026**

Aplikasi Flutter + API Laravel untuk **gerak harian, pantau kondisi, faskes, komunitas warga**, dengan **siaga gempa tetap first-class** (bukan diganti, bukan dihapus).

Tagline singkat: *Jaga raga. Jaga warga. Siap saat darurat.*

---

## 1) Posisi produk

| Bukan | Ya |
|-------|-----|
| App resep obat / telemedicine | Olahraga ringan + udara + faskes + komunitas |
| Ganti total app gempa | Gempa tetap ada (alert, konfirmasi, SOS bencana, safety board) |
| Strava murni | Lari/langkah + konteks keselamatan & RT |

**Out of scope (sengaja):** panduan “demam minum obat apa”, diagnosis, e-resep.

---

## 2) Struktur menu (rename, tanpa bongkar kerangka)

| Menu UI | Fungsi | Backend / fitur inti |
|---------|--------|----------------------|
| **Beranda** | Udara, ringkas lari/langkah, akses cepat | Air quality + activity summary + deep link |
| **Darurat kesehatan** | Bantuan medis cepat | SOS bertipe kesehatan (+ tetap bisa SOS bencana) |
| **Pantau kondisi** | Check-in harian “apakah kamu baik?” | Check-in wellness (ex check-in) |
| **Panduan** | P3K dasar + siaga gempa | Konten statis/CMS (tanpa obat) |
| **Kontak** | Darurat / medis | Emergency contacts |
| **Komunitas** | Pantau warga (aktif + safety board gempa) | Communities + agregat sehat + safety board |
| **Akun** | Profil + **profil medis singkat** opsional | User + medical profile fields |

---

## 3) Beranda (komposisi)

Dari atas ke bawah (satu layar pertama tetap sederhana):

1. **Kualitas udara** (lokasi user) — badge warna + saran olahraga luar/dalam  
2. **Ringkas gerak** — km lari / langkah hari ini (nanti modul ala Strava)  
3. **Aksi cepat** — Darurat kesehatan · Pantau kondisi · Faskes terdekat · (saat alert gempa: konfirmasi/SOS bencana naik)  
4. **Faskes terdekat** — preview map / daftar (OSM atau data publik)  
5. **Kartu siaga** — hanya menonjol jika ada gempa relevan / BELUM_MERESPONS  

**Mode dua wajah**  
- Normal: udara + gerak + faskes  
- Alert gempa: panel keselamatan mendominasi tanpa menghapus modul sehat  

---

## 4) Fitur inti per tema

### Gerak (fase Strava-like)
- Catat lari / jalan (jarak, durasi, rute sederhana)  
- Ringkasan harian/mingguan di beranda & akun  
- Belum perlu sosial penuh (kudos/club) di fase 1  

### Udara
- AQI / kategori dari provider publik (konfigurabel)  
- Simpan snapshot opsional untuk tren komunitas (agregat)  

### Faskes
- Map + daftar fasilitas kesehatan terdekat dari lokasi user  
- Filter kasar: puskesmas / klinik / RS (sesuai data yang dipakai)  
- Tanpa janji “IGD realtime”  

### Darurat kesehatan
- Tombol utama: butuh bantuan medis → notifikasi kontak + (opsional) pengelola RT  
- Bencana tetap ada sebagai aksi sekunder / otomatis saat alert gempa  

### Pantau kondisi
- Pertanyaan harian YA/TIDAK (+ eskalasi ke kontak jika tidak respons / TIDAK)  
- Rename UX saja di fase awal; logika sama dengan check-in  

### Profil medis singkat (opsional)
- Golongan darah, alergi, catatan singkat, kontak diutamakan  
- **Hanya** dibagikan saat darurat ke kontak terpercaya / alur SOS — bukan feed publik RT  

### Komunitas RT
- Yang boleh dilihat pengelola: **agregat** (berapa % check-in OK, berapa warga aktif gerak, ringkas udara wilayah)  
- Safety board gempa tetap: AMAN / BUTUH_BANTUAN / BELUM_MERESPONS  
- **Jangan** expose detail penyakit/obat warga ke RT  

### Panduan
- Siaga gempa  
- Pertolongan pertama dasar (luka, pingsan, CPR arahkan ke pelatihan resmi)  
- **Tanpa** rekomendasi obat bermerek  

### Gempa (tetap)
- Poll BMKG, FCM alert, konfirmasi keselamatan, SOS, demo, komunitas safety board  

---

## 5) Privasi (wajib di UX + API)

1. RT/keluarga melihat **skor/agregat**, bukan rekam medis.  
2. Profil medis default **privat**.  
3. Aktivitas lari: user pilih tampil di komunitas (off by default).  
4. Disclaimer: bukan pengganti layanan darurat 119/112/BMKG resmi.  

---

## 6) Roadmap (disarankan)

| Fase | Isi |
|------|-----|
| **0 — Fondasi** | Rebrand JAGARA + rename menu + API inti (auth, lokasi, gempa, SOS, check-in, komunitas, kontak) |
| **1 — Beranda sehat** | Udara + pantau kondisi + faskes map |
| **2 — Darurat & profil** | Darurat kesehatan + profil medis singkat + panduan (gempa/P3K) |
| **3 — Gerak** | Tracking lari/langkah + ringkasan |
| **4 — Komunitas sehat** | Agregat warga (udara/gerak/check-in) + safety board gempa |

Detail kontrak API fase 0: lihat `create.md`.  
Modul fase 1–4 ditambah endpoint bertahap (jangan campur semua di sprint pertama).

---

## 7) Brand

| Item | Nilai |
|------|--------|
| Nama app | **JAGARA** |
| Kepanjangan | Jaga Kesehatan dan Kebugaran Raga |
| Subtitle opsional | Sistem jaga raga & warga |
| Warna arah | Hijau sehat / teal aktif (hindari “ungu AI generic”) |
| Tone copy | Hangat, jelas, tidak menakut-nakuti; tegas saat darurat |

---

## 8) Prompt singkat agent

```text
Bangun produk JAGARA sesuai jagara.md + create.md.
JAGARA = Jaga Kesehatan dan Kebugaran Raga.
Fondasi: Laravel API + Flutter, gempa tetap ada.
UX: udara, gerak/lari, faskes, darurat kesehatan, pantau kondisi, komunitas agregat.
Jangan buat modul obat/resep. Kerjakan bertahap sesuai roadmap di jagara.md.
```
