<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\OrderGuard;
use App\Services\OrderService;
use App\Services\Realtime;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

class OrderController extends Controller
{
    public function __construct(private OrderService $orders) {}

    public function guard(OrderGuard $guard): JsonResponse
    {
        return response()->json($guard->issue())->header('Cache-Control', 'no-store');
    }

    public function store(Request $request, OrderGuard $guard): JsonResponse
    {
        $data = $request->validate([
            'customer_name' => ['required', 'string', 'max:60'],
            'customer_phone' => ['required', 'string', 'regex:/^(\+?62|0)8\d{7,11}$/'],
            'fulfilment' => ['required', Rule::in(['courier', 'pickup'])],
            'courier_code' => ['nullable', 'required_if:fulfilment,courier', $this->courierRule()],
            'note' => ['nullable', 'string', 'max:200'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.product_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'integer', 'between:1,50'],
            'items.*.options' => ['nullable', 'array', 'max:20'],
            'items.*.options.*' => ['integer', 'distinct'],
        ]);

        $data['customer_phone'] = preg_replace('/^(\+?62|0)/', '0', $data['customer_phone']);
        $order = $guard->protect($request, $data['customer_phone'], fn () => $this->orders->place($data));

        return (new OrderResource($order))->response()->setStatusCode(201);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($this->orders->expireIfOverdue($order));
    }

    /** Pelanggan mengaku sudah membayar. Kasir tetap harus mencocokkan uangnya. */
    public function claimPaid(Request $request, Order $order): OrderResource
    {
        $data = $request->validate(['payer_name' => ['nullable', 'string', 'max:60']]);
        $order = $this->orders->expireIfOverdue($order);

        return new OrderResource($this->orders->transition($order, OrderStatus::PaymentReview, $data));
    }

    public function cancel(Order $order): OrderResource
    {
        if ($order->status !== OrderStatus::PendingPayment) {
            throw new OrderException('Pesanan ini sudah tidak bisa dibatalkan sendiri. Hubungi Kopi Om.');
        }

        return new OrderResource($this->orders->transition($order, OrderStatus::Cancelled));
    }

    /** Pelanggan mengganti kurir atau memberi tahu siapa yang akan menjemput. */
    public function courier(Request $request, Order $order, Realtime $realtime): OrderResource
    {
        $data = $request->validate([
            'courier_code' => ['required', $this->courierRule()],
            'driver_name' => ['nullable', 'string', 'max:60'],
            'driver_plate' => ['nullable', 'string', 'max:15'],
            // Ditampilkan sebagai tautan ke kasir, jadi hanya https yang diterima.
            'tracking_url' => ['nullable', 'string', 'max:500', 'url:https'],
        ]);
        if (! in_array($order->status, OrderStatus::active(), true)) {
            throw new OrderException('Pesanan ini sudah selesai.');
        }

        $order->update([...$data, 'fulfilment' => 'courier']);
        $realtime->orderChanged($order);

        return new OrderResource($order);
    }

    private function courierRule(): Exists
    {
        return Rule::exists('couriers', 'code')->where('is_active', true);
    }
}
