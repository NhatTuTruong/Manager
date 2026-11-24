<?php

return [
    'api_version' => env('GOOGLE_ADS_API_VERSION', 'v21'),
    'oauth_scope' => 'https://www.googleapis.com/auth/adwords',
    'sync_days' => (int) env('GOOGLE_ADS_SYNC_DAYS', 14),
];
