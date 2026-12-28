<?php

return [

    'air_quality' => [
        'base_url' => env(
            'JAGARA_AIR_QUALITY_URL',
            'https://air-quality-api.open-meteo.com/v1/air-quality'
        ),
        'http_timeout' => (int) env('JAGARA_AIR_QUALITY_TIMEOUT', 10),
    ],

    'faskes' => [
        // Overpass API (OpenStreetMap) — data publik, tanpa API key.
        'overpass_url' => env(
            'JAGARA_OVERPASS_URL',
            'https://overpass-api.de/api/interpreter'
        ),
        'http_timeout' => (int) env('JAGARA_FASKES_TIMEOUT', 20),
        'default_radius_m' => (int) env('JAGARA_FASKES_RADIUS_M', 5000),
        'max_radius_m' => (int) env('JAGARA_FASKES_MAX_RADIUS_M', 20000),
        'max_results' => (int) env('JAGARA_FASKES_MAX_RESULTS', 30),
    ],

];
