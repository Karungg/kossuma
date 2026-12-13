<?php

return [
    'path_prefix' => trim((string) env('ADMIN_PATH_PREFIX', 'admin'), '/'),
    'stealth_404' => (bool) env('ADMIN_STEALTH_404', true),
    'require_two_factor' => (bool) env('ADMIN_REQUIRE_2FA', false),
];
