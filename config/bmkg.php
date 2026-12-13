<?php

$sources = [
    'lastql' => [
        'enabled' => (bool) env('BMKG_SOURCE_LASTQL_ENABLED', true),
        'group' => 'inatews',
        'role' => 'early_detection',
        'adapter' => 'inatews_geojson',
        'label' => 'InaTEWS lastQL',
        'url' => env(
            'BMKG_FEED_LASTQL',
            'https://bmkg-content-inatews.storage.googleapis.com/lastQL.json'
        ),
        'poll_interval_seconds' => (int) env('BMKG_POLL_LASTQL_SECONDS', 30),
        'max_items' => (int) env('BMKG_LASTQL_MAX_ITEMS', 50),
        'lookback_hours' => null,
        'quality' => 'preliminary',
    ],
    'datagempa' => [
        'enabled' => (bool) env('BMKG_SOURCE_DATAGEMPA_ENABLED', true),
        'group' => 'inatews',
        'role' => 'disseminated',
        'adapter' => 'inatews_datagempa',
        'label' => 'InaTEWS datagempa',
        'url' => env(
            'BMKG_FEED_DATAGEMPA',
            'https://bmkg-content-inatews.storage.googleapis.com/datagempa.json'
        ),
        'poll_interval_seconds' => (int) env('BMKG_POLL_DATAGEMPA_SECONDS', 60),
        'max_items' => 1,
        'lookback_hours' => null,
        'quality' => 'confirmed',
    ],
    'gempaql' => [
        'enabled' => (bool) env('BMKG_SOURCE_GEMPAQL_ENABLED', true),
        'group' => 'inatews',
        'role' => 'history',
        'adapter' => 'inatews_geojson',
        'label' => 'InaTEWS gempaQL',
        'url' => env(
            'BMKG_FEED_GEMPAQL',
            'https://bmkg-content-inatews.storage.googleapis.com/gempaQL.json'
        ),
        'poll_interval_seconds' => (int) env('BMKG_POLL_GEMPAQL_SECONDS', 300),
        'max_items' => (int) env('BMKG_GEMPAQL_MAX_ITEMS', 100),
        'lookback_hours' => (int) env('BMKG_GEMPAQL_LOOKBACK_HOURS', 24),
        'quality' => 'reference',
    ],
    'autogempa' => [
        'enabled' => (bool) env('BMKG_SOURCE_AUTOGEMPA_ENABLED', true),
        'group' => 'opendata',
        'role' => 'latest',
        'adapter' => 'opendata_infogempa',
        'label' => 'BMKG Open Data autogempa',
        'url' => env('BMKG_FEED_AUTOGEMPA', 'https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json'),
        'poll_interval_seconds' => (int) env('BMKG_POLL_AUTOGEMPA_SECONDS', 60),
        'max_items' => 1,
        'lookback_hours' => null,
        'quality' => 'confirmed',
    ],
    'gempaterkini' => [
        'enabled' => (bool) env('BMKG_SOURCE_GEMPATERKINI_ENABLED', true),
        'group' => 'opendata',
        'role' => 'significant',
        'adapter' => 'opendata_infogempa',
        'label' => 'BMKG Open Data gempaterkini',
        'url' => env('BMKG_FEED_GEMPATERKINI', 'https://data.bmkg.go.id/DataMKG/TEWS/gempaterkini.json'),
        'poll_interval_seconds' => (int) env('BMKG_POLL_GEMPATERKINI_SECONDS', 120),
        'max_items' => (int) env('BMKG_GEMPATERKINI_MAX_ITEMS', 20),
        'lookback_hours' => null,
        'quality' => 'reference',
    ],
    'gempadirasakan' => [
        'enabled' => (bool) env('BMKG_SOURCE_GEMPADIRASAKAN_ENABLED', true),
        'group' => 'opendata',
        'role' => 'felt',
        'adapter' => 'opendata_infogempa',
        'label' => 'BMKG Open Data gempadirasakan',
        'url' => env('BMKG_FEED_GEMPADIRASAKAN', 'https://data.bmkg.go.id/DataMKG/TEWS/gempadirasakan.json'),
        'poll_interval_seconds' => (int) env('BMKG_POLL_GEMPADIRASAKAN_SECONDS', 120),
        'max_items' => (int) env('BMKG_GEMPADIRASAKAN_MAX_ITEMS', 30),
        'lookback_hours' => null,
        'quality' => 'felt',
    ],
];

return [

    /*
    |--------------------------------------------------------------------------
    | Multi-source registry
    |--------------------------------------------------------------------------
    | Tambah sumber baru dengan menambahkan entri di sini + adapter normalizer.
    | Tidak perlu mengubah arsitektur poll/reconcile/alert.
    */
    'sources' => $sources,

    /*
    |--------------------------------------------------------------------------
    | Legacy feed URL map (kompatibilitas client/command lama)
    |--------------------------------------------------------------------------
    */
    'feeds' => array_map(static fn (array $source): string => $source['url'], $sources),

    'shakemap_base_url' => env('BMKG_SHAKEMAP_BASE_URL', 'https://static.bmkg.go.id/'),

    'poll_interval_seconds' => (int) env('BMKG_POLL_INTERVAL_SECONDS', 60),

    'http_timeout' => (int) env('BMKG_HTTP_TIMEOUT', 10),

    'http_retry' => (int) env('BMKG_HTTP_RETRY', 2),

    'proximity_radius_km' => (float) env('BMKG_PROXIMITY_RADIUS_KM', 200),

    /*
    |--------------------------------------------------------------------------
    | Role priority untuk pemilihan parameter utama (bukan kebenaran mutlak)
    |--------------------------------------------------------------------------
    */
    'role_priority' => [
        'disseminated' => 100,
        'latest' => 85,
        'felt' => 75,
        'significant' => 65,
        'early_detection' => 45,
        'history' => 25,
    ],

    'reconciliation' => [
        'time_tolerance_seconds' => (int) env('BMKG_RECONCILE_TIME_TOLERANCE_SECONDS', 120),
        'distance_tolerance_km' => (float) env('BMKG_RECONCILE_DISTANCE_TOLERANCE_KM', 50),
        'magnitude_tolerance' => (float) env('BMKG_RECONCILE_MAGNITUDE_TOLERANCE', 0.5),
        'depth_tolerance_km' => (float) env('BMKG_RECONCILE_DEPTH_TOLERANCE_KM', 30),
        // Jangan gabungkan hanya karena lokasi+waktu berdekatan.
        'require_magnitude_agreement' => (bool) env('BMKG_RECONCILE_REQUIRE_MAGNITUDE', true),
        'candidate_lookback_hours' => (int) env('BMKG_RECONCILE_LOOKBACK_HOURS', 48),
    ],

    'alert' => [
        // Di bawah ini: simpan data OK, tapi jangan notifikasi individu/komunitas.
        'min_magnitude' => (float) env('BMKG_ALERT_MIN_MAGNITUDE', 3.0),
        'notify_preliminary' => (bool) env('BMKG_ALERT_NOTIFY_PRELIMINARY', true),
        'notify_confirmed' => (bool) env('BMKG_ALERT_NOTIFY_CONFIRMED', true),
        'notify_uncertain' => (bool) env('BMKG_ALERT_NOTIFY_UNCERTAIN', false),
        'notify_on_parameter_update' => (bool) env('BMKG_ALERT_NOTIFY_ON_UPDATE', false),
        'notify_history_only' => (bool) env('BMKG_ALERT_NOTIFY_HISTORY_ONLY', false),
    ],

    'disclaimer' => 'Selamet adalah sistem informasi pendukung dan bukan pengganti peringatan resmi BMKG.',

];
