<?php

return [
    // Alamat dan jam buka belum diketahui; isi lewat .env. Selama kosong, halaman mengarahkan ke WhatsApp.
    'store' => [
        'name' => env('STORE_NAME', 'Kopi Om'),
        'address' => env('STORE_ADDRESS', ''),
        'maps_url' => env('STORE_MAPS_URL', ''),
        'phone' => env('STORE_PHONE', '08561000541'),
        'hours' => env('STORE_HOURS', ''),
        'accepting_orders' => (bool) env('STORE_ACCEPTING_ORDERS', true),
    ],

    // Toko tidak memesan kurir. Pelanggan membuka aplikasi kurir sendiri dan
    // membayar ongkirnya langsung ke kurir.
    'couriers' => [
        ['code' => 'gosend', 'name' => 'GoSend', 'service' => 'Instant', 'url' => 'https://www.gojek.com/gosend/'],
        ['code' => 'grabexpress', 'name' => 'GrabExpress', 'service' => 'Instant', 'url' => 'https://www.grab.com/id/express/'],
        ['code' => 'maxim', 'name' => 'Maxim', 'service' => 'Delivery', 'url' => 'https://id.taximaxim.com/'],
        ['code' => 'lalamove', 'name' => 'Lalamove', 'service' => 'Motor', 'url' => 'https://www.lalamove.com/id/'],
        ['code' => 'lainnya', 'name' => 'Kurir lain', 'service' => 'Bebas', 'url' => null],
    ],

    'qris' => [
        // Isi teks QRIS statis milik toko. Kosong = mode demo (tidak bisa dibayar).
        'static' => env('QRIS_STATIC', ''),
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', ''),
    ],

    'order' => [
        'payment_minutes' => (int) env('ORDER_PAYMENT_MINUTES', 30),
        // Nominal pesanan yang sudah selesai tidak dipakai ulang selama jeda ini,
        // supaya pembayaran telat tidak masuk ke pesanan orang lain.
        'amount_hold_minutes' => 120,
    ],

    'realtime' => [
        'url' => env('REALTIME_URL', 'http://127.0.0.1:8090'),
        'secret' => env('REALTIME_SECRET', ''),
    ],
];
