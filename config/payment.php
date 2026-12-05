<?php

$isMidtransProduction = filter_var(env('MIDTRANS_IS_PRODUCTION', false), FILTER_VALIDATE_BOOL);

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

        'mock' => [
            'label' => 'Simulasi Pembayaran Lokal',
        ],
    ],

];
