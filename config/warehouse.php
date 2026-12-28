<?php

return [
    'departments' => [
        'production' => 'Productions', 'operations' => 'Operations', 'sales' => 'Sales & Marketing',
        'business-development' => 'Business Development', 'human-resources' => 'Human Resources',
        'finance' => 'Finance & Accounts', 'administration' => 'Administration', 'projects' => 'Project',
        'md-bureau' => 'MD Bureau', 'corporate-affairs' => 'Corporate Affairs', 'procurement' => 'Procurement',
    ],
    'ice_servers' => json_decode(env('WEBRTC_ICE_SERVERS', '[]'), true) ?: [],
    'staff_initial_password' => env('STAFF_INITIAL_PASSWORD'),
    'archive_after_days' => (int) env('WAREHOUSE_ARCHIVE_AFTER_DAYS', 0),
    'passwords' => [
        'admin' => env('ADMIN_PASSWORD'),
        'production' => env('PRODUCTION_PASSWORD'),
        'operations' => env('OPERATIONS_PASSWORD'),
        'sales' => env('SALES_PASSWORD'),
    ],
];
