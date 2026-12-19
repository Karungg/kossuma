<?php

$isMidtransProduction = filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOL);
$isDokuProduction = filter_var(env('DOKU_IS_PRODUCTION', false), FILTER_VALIDATE_BOOL);

return [

    'default' => env('PAYMENT_GATEWAY', 'midtrans'),

    'expiry_minutes' => max(15, (int) env('PAYMENT_EXPIRY_MINUTES', 1440)),

    'drivers' => [
        'midtrans' => [
            'merchant_id' => env('MIDTRANS_MERCHANT_ID'),
            'client_key' => env('MIDTRANS_CLIENT_KEY'),
            'server_key' => env('MIDTRANS_SERVER_KEY'),
            'signature_secret_key' => env('MIDTRANS_SIGNATURE_SECRET_KEY'),
            'is_production' => $isMidtransProduction,
            'connect_timeout' => max(3, (int) env('MIDTRANS_CONNECT_TIMEOUT', 10)),
            'timeout' => max(5, (int) env('MIDTRANS_TIMEOUT', 25)),
            'snap_base_url' => $isMidtransProduction
                ? 'https://app.midtrans.com'
                : 'https://app.sandbox.midtrans.com',
            'core_api_base_url' => $isMidtransProduction
                ? 'https://api.midtrans.com'
                : 'https://api.sandbox.midtrans.com',
            'snap_js_url' => $isMidtransProduction
                ? 'https://app.midtrans.com/snap/snap.js'
                : 'https://app.sandbox.midtrans.com/snap/snap.js',
            'enabled_payments' => array_values(array_filter(
                array_map(
                    static fn (string $channel): string => trim($channel),
                    explode(',', (string) env('MIDTRANS_ENABLED_PAYMENTS', '')),
                ),
                static fn (string $channel): bool => $channel !== '',
            )),
        ],

        'doku' => [
            'client_id' => env('DOKU_CLIENT_ID'),
            'secret_key' => env('DOKU_SECRET_KEY'),
            'is_production' => $isDokuProduction,
            'connect_timeout' => max(3, (int) env('DOKU_CONNECT_TIMEOUT', 10)),
            'timeout' => max(5, (int) env('DOKU_TIMEOUT', 25)),
            'base_url' => env('DOKU_BASE_URL') ?: ($isDokuProduction
                ? 'https://api.doku.com'
                : 'https://api-sandbox.doku.com'),
            'checkout_js_url' => env(
                'DOKU_CHECKOUT_JS_URL',
                'https://jokul.doku.com/jokul-checkout-js/v1/jokul-checkout-1.0.0.js',
            ),
            'notification_path' => env('DOKU_NOTIFICATION_PATH', '/api/webhooks/payments/doku'),
            'replay_ttl_seconds' => max(60, (int) env('DOKU_REPLAY_TTL_SECONDS', 86400)),
            'enabled_payments' => array_values(array_filter(
                array_map(
                    static fn (string $channel): string => trim($channel),
                    explode(',', (string) env('DOKU_ENABLED_PAYMENTS', '')),
                ),
                static fn (string $channel): bool => $channel !== '',
            )),
        ],

        'mock' => [
            'label' => 'Simulasi Pembayaran Lokal',
        ],
    ],

];
