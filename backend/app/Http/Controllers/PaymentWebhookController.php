<?php

namespace App\Http\Controllers;

use App\Services\OrderService;
use Illuminate\Http\Request;

/**
 * Notifikasi uang masuk dari penyedia pembayaran atau pembaca mutasi.
 * X-Signature = hex(hmac-sha256("{X-Timestamp}.{body}", PAYMENT_WEBHOOK_SECRET)).
 */
class PaymentWebhookController extends Controller
{
    private const MAX_SKEW_SECONDS = 300;

    public function __invoke(Request $request, OrderService $orders): array
    {
        $secret = (string) config('kopiom.qris.webhook_secret');
        abort_if($secret === '', 404);

        $timestamp = (string) $request->header('X-Timestamp');
        $expected = hash_hmac('sha256', "{$timestamp}.{$request->getContent()}", $secret);
        abort_unless(
            hash_equals($expected, (string) $request->header('X-Signature'))
                && ctype_digit($timestamp)
                && abs(time() - (int) $timestamp) <= self::MAX_SKEW_SECONDS,
            401,
        );

        $data = $request->validate([
            'reference' => ['required', 'string', 'max:100'],
            'amount' => ['required', 'integer', 'min:1'],
        ]);

        return ['matched' => $orders->recordPayment($data['reference'], $data['amount'])->order_id !== null];
    }
}
