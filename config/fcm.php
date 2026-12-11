<?php

return [

    'enabled' => (bool) env('FCM_ENABLED', false),

    'project_id' => env('FCM_PROJECT_ID'),

    /*
    | Path ke file JSON service account Firebase / Google Cloud.
    | Contoh: storage/app/firebase-credentials.json
    */
    'credentials_path' => env('FCM_CREDENTIALS_PATH'),

    'token_uri' => 'https://oauth2.googleapis.com/token',

    'scope' => 'https://www.googleapis.com/auth/firebase.messaging',

    'http_timeout' => (int) env('FCM_HTTP_TIMEOUT', 15),

];
