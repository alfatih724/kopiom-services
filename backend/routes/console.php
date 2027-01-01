<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Services\OrderService;
use App\Services\QrisService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use QrisDinamis\Exception\InvalidQrisException;

Artisan::command('orders:expire', function (OrderService $orders) {
    Order::where('status', OrderStatus::PendingPayment)->where('expires_at', '<', now())
        ->each(fn (Order $order) => $orders->expireIfOverdue($order));
})->purpose('Tutup pesanan yang lewat batas bayar');

Schedule::command('orders:expire')->everyMinute();

Artisan::command('qris:check', function (QrisService $qris) {
    try {
        $merchant = $qris->merchant();
    } catch (InvalidQrisException $e) {
        $this->error($e->getMessage());

        return 1;
    }
    if ($qris->isDemo()) {
        $this->warn('QRIS_STATIC kosong: memakai QRIS demo yang tidak bisa dibayar.');
    }
    $this->table(['Merchant', 'Kota', 'NMID', 'Jenis'], [[
        $merchant->merchantName, $merchant->merchantCity, $merchant->nmid() ?? '-', $merchant->isStatic() ? 'statis' : 'dinamis',
    ]]);

    return 0;
})->purpose('Periksa QRIS statis di .env dan tampilkan pemiliknya');
