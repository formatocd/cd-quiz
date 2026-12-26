<?php

return [
    'supported_locales' => [
        'es' => 'Español',
        'en' => 'English',
        'it' => 'Italiano',
        'fr' => 'Français',
        'de' => 'Deutsch',
    ],

    'realtime_driver' => env('REALTIME_DRIVER', 'polling'),

    'polling_interval_ms' => (int) env('POLLING_INTERVAL_MS', 1200),

    'grace_margin_ms' => (int) env('GRACE_MARGIN_MS', 500),

    'smtp_enabled' => (bool) env('CDQUIZ_SMTP_ENABLED', false),

    'install_lock_path' => storage_path('app/.installed'),

    'enforce_install_lock' => env('CDQUIZ_ENFORCE_INSTALL_LOCK', true),
    'enforce_install_lock_in_tests' => false,
];
