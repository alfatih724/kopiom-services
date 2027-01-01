<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminOrderResource;
use App\Models\Order;
use App\Models\PaymentNotification;
use App\Services\OrderService;
use App\Services\Realtime;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderController extends Controller
{
    public function index(Realtime $realtime): array
    {
        $active = Order::with('items', 'courier')->whereIn('status', OrderStatus::active())->oldest()->get();
        $done = Order::with('items', 'courier')->whereNotIn('status', OrderStatus::active())->latest('updated_at')->limit(20)->get();

        return [
            'active' => AdminOrderResource::collection($active->reject->isPaymentOverdue()->values()),
            'done' => AdminOrderResource::collection($done),
            'unmatched_payments' => PaymentNotification::with('order:id,code')->where('needs_attention', true)->latest()->get()
                ->map(fn ($n) => [
                    'id' => $n->id, 'reference' => $n->reference, 'amount' => $n->amount,
                    'order_code' => $n->order?->code, 'created_at' => $n->created_at->toIso8601String(),
                ]),
            'stream_ticket' => $realtime->ticket(Realtime::ADMIN_CHANNEL),
        ];
    }

    public function updateStatus(Request $request, int $id, OrderService $orders): AdminOrderResource
    {
        $data = $request->validate([
            'status' => ['required', Rule::enum(OrderStatus::class)->except([OrderStatus::Expired, OrderStatus::PaymentReview])],
            'pickup_code' => ['nullable', 'string'],
        ]);
        $order = Order::findOrFail($id);
        $to = OrderStatus::from($data['status']);
        $extra = [];

        if ($to === OrderStatus::HandedOver && ! hash_equals($order->pickup_code, $data['pickup_code'] ?? '')) {
            throw ValidationException::withMessages(['pickup_code' => 'Kode ambil tidak cocok. Tanyakan lagi ke kurir.']);
        }
        if ($to === OrderStatus::PendingPayment) {
            // Klaim bayar ditolak: beri waktu baru untuk mencoba lagi.
            $extra['expires_at'] = $orders->paymentDeadline();
        }

        return new AdminOrderResource($orders->transition($order, $to, $extra));
    }

    /** Kasir sudah membuka WhatsApp untuk mengabari pelanggan soal status ini. */
    public function markNotified(Request $request, int $id, Realtime $realtime): Response
    {
        $data = $request->validate(['status' => ['required', Rule::enum(OrderStatus::class)]]);
        $order = Order::findOrFail($id);
        $order->update(['wa_notified_status' => $data['status']]);
        $realtime->orderChanged($order);

        return response()->noContent();
    }

    public function resolvePayment(int $id): Response
    {
        PaymentNotification::findOrFail($id)->update(['needs_attention' => false]);

        return response()->noContent();
    }
}
