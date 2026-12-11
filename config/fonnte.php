<?php

return [

    'base_url' => env('FONNTE_BASE_URL', 'https://api.fonnte.com'),

    'token' => env('FONNTE_TOKEN'),

    'country_code' => env('FONNTE_COUNTRY_CODE', '62'),

    'http_timeout' => (int) env('FONNTE_HTTP_TIMEOUT', 15),

];
