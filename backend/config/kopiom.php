<?php

return [
    // Nilai awal. Yang disimpan dari halaman admin (tabel settings) selalu menang; lihat StoreSettings.
    'timezone' => env('STORE_TIMEZONE', 'Asia/Jakarta'),

    'store' => [
        'name' => env('STORE_NAME', 'Kopi Om'),
        'address' => env('STORE_ADDRESS', ''),
        'maps_url' => env('STORE_MAPS_URL', ''),
        'phone' => env('STORE_PHONE', '08561000541'),
        'hours' => env('STORE_HOURS', ''),
        'accepting_orders' => (bool) env('STORE_ACCEPTING_ORDERS', true),
    ],

    'qris' => [
        // Isi teks QRIS statis milik toko. Kosong = mode demo (tidak bisa dibayar).
        'static' => env('QRIS_STATIC', ''),
        'webhook_secret' => env('PAYMENT_WEBHOOK_SECRET', ''),
    ],

    // Login admin dengan Google. Kosong = login memakai kata sandi.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID', ''),
        'keep_password' => (bool) env('ADMIN_PASSWORD_LOGIN', false),
    ],

    // Cloudflare Turnstile. Kosong = tidak dipakai; pemeriksaan bot lainnya tetap aktif.
    'turnstile' => [
        'site_key' => env('TURNSTILE_SITE_KEY', ''),
        'secret' => env('TURNSTILE_SECRET', ''),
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
