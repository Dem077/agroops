<?php

return [
    'departments' => [
        'production' => 'Production', 'operations' => 'Operations', 'sales' => 'Sales & Marketing',
        'business-development' => 'Business Development', 'human-resources' => 'Human Resources',
        'finance' => 'Finance & Accounts', 'administration' => 'Administration', 'projects' => 'Project',
        'md-bureau' => 'MD Bureau', 'corporate-affairs' => 'Corporate Affairs', 'procurement' => 'Procurement',
    ],
    'ice_servers' => json_decode(env('WEBRTC_ICE_SERVERS', '[]'), true) ?: [],
    'turn' => [
        'host' => env('TURN_HOST'),
        'secret' => env('TURN_SHARED_SECRET'),
        'port' => (int) env('TURN_PORT', 3478),
        'tls_port' => env('TURN_TLS_PORT'),
        'ttl' => (int) env('TURN_CREDENTIAL_TTL', 3600),
        'force_relay' => (bool) env('WEBRTC_FORCE_RELAY', false),
    ],
    'push' => [
        'public_key' => env('WEBPUSH_PUBLIC_KEY'),
        'private_key' => env('WEBPUSH_PRIVATE_KEY'),
        'subject' => env('WEBPUSH_SUBJECT', env('APP_URL')),
    ],
    'staff_initial_password' => env('STAFF_INITIAL_PASSWORD'),
    'archive_after_days' => (int) env('WAREHOUSE_ARCHIVE_AFTER_DAYS', 0),
    'passwords' => [
        'admin' => env('ADMIN_PASSWORD'),
        'production' => env('PRODUCTION_PASSWORD'),
        'operations' => env('OPERATIONS_PASSWORD'),
        'sales' => env('SALES_PASSWORD'),
    ],
];
