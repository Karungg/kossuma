<?php

$isKiriminAjaProduction = filter_var(env('KIRIMINAJA_IS_PRODUCTION', false), FILTER_VALIDATE_BOOL);

return [

    'default' => env('SHIPPING_GATEWAY', 'mock'),

    'cache_ttl_seconds' => max(30, (int) env('SHIPPING_RATE_CACHE_TTL', 120)),

    'drivers' => [
        'kiriminaja' => [
            'label' => 'KiriminAja',
            'api_key' => env('KIRIMINAJA_API_KEY'),
            'webhook_secret' => env('KIRIMINAJA_WEBHOOK_SECRET'),
            'is_production' => $isKiriminAjaProduction,
            'base_url' => env('KIRIMINAJA_BASE_URL') ?: (
                $isKiriminAjaProduction
                    ? 'https://client.kiriminaja.com'
                    : 'https://tdev.kiriminaja.com'
            ),
            'connect_timeout' => max(3, (int) env('KIRIMINAJA_CONNECT_TIMEOUT', 8)),
            'timeout' => max(5, (int) env('KIRIMINAJA_TIMEOUT', 20)),
            'enabled_couriers' => array_values(array_filter(
                array_map(
                    static fn (string $courier): string => strtolower(trim($courier)),
                    explode(',', (string) env('KIRIMINAJA_ENABLED_COURIERS', 'gosend,paxel,jne,jnt,sicepat')),
                ),
                static fn (string $courier): bool => $courier !== '',
            )),
        ],

        'mock' => [
            'label' => 'Simulasi Kurir Lokal',
            'webhook_secret' => env('MOCK_SHIPPING_WEBHOOK_SECRET', 'mock-shipping-secret'),
        ],
    ],

    'couriers' => [
        'kurir koperasi kossuma' => [
            'name' => 'Kurir Koperasi Kossuma',
            'phone' => '0812-8900-5544',
            'whatsapp' => '6281289005544',
            'tracking_url' => null,
            'notes' => 'Koordinator pengiriman internal Koperasi Kossuma Kota Bogor.',
        ],
        'paxel' => [
            'name' => 'Paxel',
            'phone' => '021-5082-0800',
            'whatsapp' => '6285574670318',
            'tracking_url' => 'https://paxel.co/id/lacak-pengiriman?awb={tracking_number}',
            'notes' => 'Layanan pengiriman dingin dan same-day Paxel.',
        ],
        'gosend' => [
            'name' => 'GoSend',
            'phone' => '021-5084-9000',
            'whatsapp' => null,
            'tracking_url' => 'https://www.gojek.com/id-id/gosend',
            'notes' => 'Pengiriman instan dalam kota melalui GoSend.',
        ],
        'lalamove' => [
            'name' => 'Lalamove',
            'phone' => '021-5010-6688',
            'whatsapp' => null,
            'tracking_url' => 'https://www.lalamove.com/id',
            'notes' => 'Pengiriman instan Lalamove.',
        ],
        'jne' => [
            'name' => 'JNE',
            'phone' => '021-2927-8888',
            'whatsapp' => '6281119002020',
            'tracking_url' => 'https://www.jne.co.id/id/tracking/trace',
            'notes' => 'Layanan pelanggan dan pelacakan resi JNE.',
        ],
        'j&t' => [
            'name' => 'J&T Express',
            'phone' => '021-8066-1888',
            'whatsapp' => '628118466188',
            'tracking_url' => 'https://jet.co.id/track',
            'notes' => 'Layanan pelanggan dan pelacakan resi J&T Express.',
        ],
        'sicepat' => [
            'name' => 'SiCepat',
            'phone' => '021-5020-0050',
            'whatsapp' => '6281299666088',
            'tracking_url' => 'https://www.sicepat.com/checkAwb',
            'notes' => 'Layanan pelanggan dan pelacakan resi SiCepat.',
        ],
        'ambil sendiri di koperasi' => [
            'name' => 'Ambil Sendiri di Koperasi',
            'phone' => '0812-8900-5544',
            'whatsapp' => '6281289005544',
            'tracking_url' => null,
            'notes' => 'Pengambilan langsung di Gerai Koperasi Kossuma Kota Bogor.',
        ],
    ],

    'fallback' => [
        'phone' => '0812-8900-5544',
        'whatsapp' => '6281289005544',
        'tracking_url' => null,
        'notes' => 'Hubungi tim logistik Koperasi Kossuma untuk bantuan tindak lanjut kurir.',
    ],

];
