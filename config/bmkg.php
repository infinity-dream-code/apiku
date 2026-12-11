<?php

return [

    'feeds' => [
        'autogempa' => env('BMKG_FEED_AUTOGEMPA', 'https://data.bmkg.go.id/DataMKG/TEWS/autogempa.json'),
        'gempaterkini' => env('BMKG_FEED_GEMPATERKINI', 'https://data.bmkg.go.id/DataMKG/TEWS/gempaterkini.json'),
        'gempadirasakan' => env('BMKG_FEED_GEMPADIRASAKAN', 'https://data.bmkg.go.id/DataMKG/TEWS/gempadirasakan.json'),
    ],

    'shakemap_base_url' => env('BMKG_SHAKEMAP_BASE_URL', 'https://static.bmkg.go.id/'),

    'poll_interval_seconds' => (int) env('BMKG_POLL_INTERVAL_SECONDS', 60),

    'http_timeout' => (int) env('BMKG_HTTP_TIMEOUT', 10),

    'http_retry' => (int) env('BMKG_HTTP_RETRY', 2),

    'proximity_radius_km' => (float) env('BMKG_PROXIMITY_RADIUS_KM', 200),

];
