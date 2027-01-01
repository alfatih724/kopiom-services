<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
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
        $this->warn('QRIS toko belum diisi: memakai QRIS demo yang tidak bisa dibayar.');
    }
    $this->table(['Merchant', 'Kota', 'NMID', 'Jenis'], [[
        $merchant->merchantName, $merchant->merchantCity, $merchant->nmid() ?? '-', $merchant->isStatic() ? 'statis' : 'dinamis',
    ]]);

    return 0;
})->purpose('Periksa QRIS statis toko dan tampilkan pemiliknya');

Artisan::command('admin:owner {email}', function (string $email) {
    $user = User::updateOrCreate(['email' => mb_strtolower($email)], ['role' => 'owner', 'is_active' => true, 'google_sub' => null, 'name' => 'Pemilik']);
    $this->info("{$email} sekarang pemilik dan bisa masuk dengan Google.");
})->purpose('Daftarkan email sebagai pemilik, misalnya saat tidak ada yang bisa masuk');
