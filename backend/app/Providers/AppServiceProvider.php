<?php

namespace App\Providers;

use App\Models\User;
use App\Services\StoreSettings;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(StoreSettings::class);
    }

    public function boot(): void
    {
        // Pemilik mengatur menu, harga, QRIS, dan akun. Kasir hanya pesanan dan stok.
        Gate::define('manage', fn (User $user) => $user->isOwner());

        // Dibatasi per akun juga, karena alamat IP bisa dipalsukan kalau port dibuka tanpa reverse proxy.
        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower((string) $request->input('email'));

            return [Limit::perMinute(5)->by("{$email}|{$request->ip()}"), Limit::perMinute(10)->by("akun:{$email}"), Limit::perMinute(30)->by($request->ip())];
        });
    }
}
