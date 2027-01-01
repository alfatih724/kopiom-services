<?php

namespace App\Services;

use App\Models\Order;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Jembatan ke layanan Go di folder /realtime. */
class Realtime
{
    public const ADMIN_CHANNEL = 'admin';

    private const TICKET_HOURS = 6;

    public function ticket(string $channel): string
    {
        $payload = rtrim(strtr(base64_encode(json_encode([
            'ch' => $channel,
            'exp' => now()->addHours(self::TICKET_HOURS)->timestamp,
        ])), '+/', '-_'), '=');

        return $payload.'.'.$this->sign("ticket.{$payload}");
    }

    /**
     * Dikirim setelah respons selesai. Gagal kirim tidak menggagalkan pesanan:
     * halaman tetap menyegarkan status secara berkala.
     */
    public function orderChanged(Order $order): void
    {
        $body = json_encode([
            'channels' => [$order->channel(), self::ADMIN_CHANNEL],
            'data' => ['code' => $order->code, 'status' => $order->status->value],
        ]);

        defer(function () use ($body) {
            $timestamp = (string) time();
            try {
                Http::connectTimeout(1)->timeout(2)
                    ->withHeaders([
                        'X-Timestamp' => $timestamp,
                        'X-Signature' => $this->sign("event.{$timestamp}.{$body}"),
                    ])
                    ->withBody($body)
                    ->post(config('kopiom.realtime.url').'/internal/events')
                    ->throw();
            } catch (Throwable $e) {
                Log::warning('Event realtime gagal dikirim', ['error' => $e->getMessage()]);
            }
        });
    }

    private function sign(string $message): string
    {
        return hash_hmac('sha256', $message, (string) config('kopiom.realtime.secret'));
    }
}
