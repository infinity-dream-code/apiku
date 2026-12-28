<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Batas waktu konfirmasi keselamatan (setelah gempa)
    |--------------------------------------------------------------------------
    */
    'safety_no_response_hours' => (int) env('SAFETY_NO_RESPONSE_HOURS', 6),

    /*
    |--------------------------------------------------------------------------
    | Usia maksimal lokasi untuk matching gempa
    |--------------------------------------------------------------------------
    |
    | User dengan last_location_at lebih lama dari ini tidak di-match
    | (kurangi alarm di lokasi lama). 0 = matikan filter.
    |
    */
    'location_max_age_hours' => (int) env('LOCATION_MAX_AGE_HOURS', 24),

    // Nama desa/kelurahan untuk pesan darurat.
    'place_name' => [
        'enabled' => (bool) env('PLACE_NAME_ENABLED', true),
        'url' => env('PLACE_NAME_URL', 'https://nominatim.openstreetmap.org/reverse'),
        'timeout' => (int) env('PLACE_NAME_TIMEOUT', 4),
    ],

    /*
    |--------------------------------------------------------------------------
    | Check-in harian (wellness / "apakah kamu aman?")
    |--------------------------------------------------------------------------
    |
    | Alur:
    | 1. Notifikasi harian dengan pilihan YA / TIDAK
    | 2. Belum balas N jam → warning FCM ke user
    | 3. Masih belum balas M jam setelah warning → WA kontak darurat + lokasi
    | 4. Jawab TIDAK → langsung WA kontak darurat
    |
    | Tidak merespons BUKAN bukti kecelakaan.
    |
    */
    'check_in' => [
        'enabled' => (bool) env('CHECK_IN_ENABLED', true),
        'time' => env('CHECK_IN_TIME', '09:00'),
        'timezone' => env('CHECK_IN_TIMEZONE', 'Asia/Jakarta'),
        'question' => env('CHECK_IN_QUESTION', 'Apakah kondisi Anda baik hari ini?'),
        'warning_after_hours' => (int) env('CHECK_IN_WARNING_HOURS', 36),
        'emergency_after_warning_hours' => (int) env('CHECK_IN_EMERGENCY_HOURS', 6),
    ],

    /*
    |--------------------------------------------------------------------------
    | Mode demo gempa
    |--------------------------------------------------------------------------
    |
    | Mengizinkan membuat gempa simulasi dekat lokasi user agar bisa diuji
    | tanpa harus berada di lokasi gempa BMKG sungguhan.
    | Default OFF. Nyalakan hanya saat uji lokal: DEMO_MODE_ENABLED=true
    |
    */
    'demo' => [
        'enabled' => (bool) env('DEMO_MODE_ENABLED', false),
        'default_magnitude' => (float) env('DEMO_EARTHQUAKE_MAGNITUDE', 5.0),
        'default_offset_km' => (float) env('DEMO_EARTHQUAKE_OFFSET_KM', 15),
        'default_depth_km' => (float) env('DEMO_EARTHQUAKE_DEPTH_KM', 10),
    ],

    /*
    |--------------------------------------------------------------------------
    | OTP WhatsApp (Fonnte)
    |--------------------------------------------------------------------------
    */
    /*
    |--------------------------------------------------------------------------
    | Mode komunitas (RT / desa / instansi)
    |--------------------------------------------------------------------------
    */
    'community' => [
        'enabled' => (bool) env('COMMUNITY_MODE_ENABLED', true),
        'code_prefix' => env('COMMUNITY_CODE_PREFIX', 'ID'),
        // SOS / butuh bantuan / check-in: ikut WA ke owner/admin komunitas warga.
        // Jika nomor RT = kontak darurat, hanya dikirim sekali.
        'notify_managers_on_alert' => (bool) env('COMMUNITY_NOTIFY_MANAGERS_ON_ALERT', true),
    ],

    'otp' => [
        'length' => (int) env('OTP_LENGTH', 6),
        'expire_minutes' => (int) env('OTP_EXPIRE_MINUTES', 5),
        'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'verification_token_minutes' => (int) env('OTP_VERIFICATION_TOKEN_MINUTES', 15),
        'required_on_register' => (bool) env('OTP_REQUIRED_ON_REGISTER', true),
        'required_on_emergency_contact' => (bool) env('OTP_REQUIRED_ON_EMERGENCY_CONTACT', true),
    ],

];


