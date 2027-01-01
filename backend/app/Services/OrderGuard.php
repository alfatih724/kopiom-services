<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Menahan pesanan dari bot tanpa mengganggu pembeli: kolom jebakan, token sekali pakai yang
 * diambil saat checkout dibuka, waktu isi minimal, dan batas pesanan yang belum dibayar.
 * Cloudflare Turnstile ikut diperiksa kalau kuncinya diisi.
 */
class OrderGuard
{
    private const MIN_SECONDS = 3;

    private const MAX_SECONDS = 7200;

    private const MAX_UNPAID_PER_PHONE = 3;

    /** @return array{token: string, turnstile_site_key: string|null} */
    public function issue(): array
    {
        $payload = now()->timestamp.'.'.Str::random(24);

        return ['token' => "{$payload}.{$this->sign($payload)}", 'turnstile_site_key' => config('kopiom.turnstile.site_key') ?: null];
    }

    /**
     * @template T
     *
     * @param  callable(): T  $place
     * @return T
     */
    public function protect(Request $request, string $phone, callable $place): mixed
    {
        if (filled($request->input('website'))) { // kolom tersembunyi; manusia tidak pernah mengisinya
            $this->refuse('jebakan');
        }
        $key = $this->checkToken((string) $request->input('guard_token'));
        $this->checkTurnstile((string) $request->input('turnstile_token'), (string) $request->ip());
        $this->checkUnpaid($phone);

        if (! Cache::add($key, 1, self::MAX_SECONDS)) {
            $this->refuse('token dipakai ulang');
        }
        try {
            return $place();
        } catch (Throwable $e) {
            Cache::forget($key); // pesanan gagal, misalnya menu habis: pembeli boleh mencoba lagi
            throw $e;
        }
    }

    private function checkToken(string $token): string
    {
        [$time, $nonce, $signature] = array_pad(explode('.', $token, 3), 3, '');
        if (! ctype_digit($time) || ! hash_equals($this->sign("{$time}.{$nonce}"), $signature)) {
            $this->refuse('token palsu');
        }
        $age = now()->timestamp - (int) $time;
        if ($age < self::MIN_SECONDS || $age > self::MAX_SECONDS) {
            $this->refuse("umur token {$age} detik");
        }

        return "order-guard:{$nonce}";
    }

    private function checkTurnstile(string $token, string $ip): void
    {
        $secret = (string) config('kopiom.turnstile.secret');
        if ($secret === '') {
            return;
        }
        try {
            $passed = Http::asForm()->connectTimeout(3)->timeout(5)
                ->post('https://challenges.cloudflare.com/turnstile/v0/siteverify', ['secret' => $secret, 'response' => $token, 'remoteip' => $ip])
                ->throw()->json('success') === true;
        } catch (Throwable $e) {
            // Gangguan di Cloudflare tidak boleh menutup toko; pemeriksaan lain tetap berlaku.
            Log::warning('Turnstile tidak bisa dihubungi', ['error' => $e->getMessage()]);

            return;
        }
        if (! $passed) {
            $this->refuse('turnstile', 'Pemeriksaan keamanan belum berhasil. Coba sekali lagi, atau pesan lewat WhatsApp.');
        }
    }

    private function checkUnpaid(string $phone): void
    {
        $unpaid = Order::where('customer_phone', $phone)->where('status', OrderStatus::PendingPayment)->where('expires_at', '>', now())->count();
        if ($unpaid >= self::MAX_UNPAID_PER_PHONE) {
            throw new OrderException('Nomor ini masih punya '.$unpaid.' pesanan yang belum dibayar. Bayar atau batalkan dulu salah satunya.', 429);
        }
    }

    private function refuse(string $reason, string $message = 'Pesanan tidak bisa diproses. Muat ulang halaman ini, lalu coba lagi.'): never
    {
        Log::info('Pesanan ditolak penjaga bot', ['alasan' => $reason]);
        throw new OrderException($message, 422);
    }

    private function sign(string $payload): string
    {
        return hash_hmac('sha256', "order-guard.{$payload}", (string) config('app.key'));
    }
}
