<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Exceptions\OrderException;
use App\Models\Order;
use App\Models\PaymentNotification;
use App\Models\Product;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    private const MAX_UNIQUE_DISCOUNT = 99;

    private const PLACE_ATTEMPTS = 5;

    public function __construct(private QrisService $qris, private Realtime $realtime) {}

    /** @param array<string, mixed> $data data yang sudah divalidasi */
    public function place(array $data): Order
    {
        if (! config('kopiom.store.accepting_orders')) {
            throw new OrderException('Kopi Om sedang tidak menerima pesanan online.', 503);
        }

        $items = $this->priceItems($data['items']);
        $subtotal = array_sum(array_map(fn ($i) => $i['price'] * $i['qty'], $items));
        $this->releaseHeldAmounts();

        for ($attempt = 1; ; $attempt++) {
            $discount = $this->pickUniqueDiscount($subtotal);
            $total = $subtotal - $discount;
            try {
                $order = DB::transaction(function () use ($data, $items, $subtotal, $discount, $total) {
                    $order = Order::create([
                        'token' => Str::random(40),
                        'code' => 'OM-'.$this->readableCode(5),
                        'customer_name' => $data['customer_name'],
                        'customer_phone' => $data['customer_phone'],
                        'fulfilment' => $data['fulfilment'],
                        'courier_code' => $data['fulfilment'] === 'courier' ? $data['courier_code'] : null,
                        'note' => $data['note'] ?? null,
                        'subtotal' => $subtotal,
                        'unique_discount' => $discount,
                        'total' => $total,
                        'payable_key' => $total,
                        'qris_payload' => $this->qris->forAmount($total),
                        'status' => OrderStatus::PendingPayment,
                        'pickup_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT),
                        'expires_at' => now()->addMinutes(config('kopiom.order.payment_minutes')),
                    ]);
                    $order->items()->createMany($items);

                    return $order;
                });
                break;
            } catch (UniqueConstraintViolationException $e) {
                // Pesanan lain mengambil nominal yang sama pada saat bersamaan.
                if ($attempt >= self::PLACE_ATTEMPTS) {
                    throw $e;
                }
            }
        }

        $this->realtime->orderChanged($order);

        return $order;
    }

    /** @param array<string, mixed> $extra */
    public function transition(Order $order, OrderStatus $to, array $extra = []): Order
    {
        $from = $order->status;
        if (! $from->canBecome($to)) {
            throw new OrderException('Status pesanan sudah berubah. Muat ulang halaman ini.');
        }
        if ($to === OrderStatus::Paid) {
            $extra['paid_at'] = now();
        }

        // Syarat status lama mencegah dua perubahan bersamaan saling menimpa.
        $changed = Order::whereKey($order->id)->where('status', $from->value)
            ->update(['status' => $to->value, ...$extra]);
        if ($changed === 0) {
            throw new OrderException('Status pesanan sudah berubah. Muat ulang halaman ini.');
        }

        $order->refresh();
        $this->realtime->orderChanged($order);

        return $order;
    }

    public function expireIfOverdue(Order $order): Order
    {
        if (! $order->isPaymentOverdue()) {
            return $order;
        }
        try {
            return $this->transition($order, OrderStatus::Expired);
        } catch (OrderException) {
            return $order->refresh();
        }
    }

    /** Uang masuk dari penyedia pembayaran; `reference` membuatnya aman diulang. */
    public function recordPayment(string $reference, int $amount): PaymentNotification
    {
        return DB::transaction(function () use ($reference, $amount) {
            $notification = PaymentNotification::createOrFirst(['reference' => $reference], ['amount' => $amount]);
            if (! $notification->wasRecentlyCreated) {
                return $notification;
            }

            $order = Order::where('payable_key', $amount)->first();
            $notification->order_id = $order?->id;
            if ($order?->status->canBecome(OrderStatus::Paid)) {
                $this->transition($order, OrderStatus::Paid);
            } else {
                // Cocok dengan pesanan yang sudah dikonfirmasi kasir = wajar. Selain itu perlu dicek.
                $confirmedByCashier = $order !== null
                    && $order->paid_at !== null
                    && $order->status !== OrderStatus::Cancelled
                    && ! PaymentNotification::where('order_id', $order->id)->exists();
                $notification->needs_attention = ! $confirmedByCashier;
            }
            $notification->save();

            return $notification;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function priceItems(array $lines): array
    {
        $products = Product::findMany(array_column($lines, 'product_id'))->keyBy('id');

        return array_map(function (array $line, int $i) use ($products) {
            $product = $products[$line['product_id']] ?? null;
            if (! $product?->is_available) {
                throw ValidationException::withMessages([
                    "items.{$i}.product_id" => ($product->name ?? 'Menu ini').' sedang habis. Hapus dari keranjang dulu.',
                ]);
            }
            $temp = $line['temp'] ?? $product->temps[0] ?? null;
            if ($temp !== null && ! in_array($temp, $product->temps, true)) {
                throw ValidationException::withMessages(["items.{$i}.temp" => "{$product->name} tidak tersedia dalam pilihan itu."]);
            }

            $chosen = $line['addons'] ?? [];
            $addons = array_values(array_filter($product->addons ?? [], fn ($a) => in_array($a['code'], $chosen, true)));
            if (count($addons) !== count($chosen)) {
                throw ValidationException::withMessages(["items.{$i}.addons" => "Tambahan untuk {$product->name} tidak tersedia."]);
            }

            return [
                'product_id' => $product->id,
                'name' => $product->name,
                // Harga satuan sudah termasuk tambahannya.
                'price' => $product->price + array_sum(array_column($addons, 'price')),
                'addons' => array_map(fn ($a) => ['name' => $a['name'], 'price' => $a['price']], $addons),
                'qty' => $line['qty'],
                'temp' => $temp,
                'sugar' => $product->has_sugar ? ($line['sugar'] ?? 'normal') : null,
            ];
        }, $lines, array_keys($lines));
    }

    /** Potongan Rp1–99 membuat tiap nominal unik, jadi uang masuk bisa dicocokkan. */
    private function pickUniqueDiscount(int $subtotal): int
    {
        $max = min(self::MAX_UNIQUE_DISCOUNT, $subtotal - 1);
        $taken = Order::whereBetween('payable_key', [$subtotal - $max, $subtotal - 1])->pluck('payable_key')->all();
        $free = array_values(array_diff(range(1, $max), array_map(fn ($t) => $subtotal - $t, $taken)));
        if ($free === []) {
            throw new OrderException('Antrean pembayaran sedang penuh. Coba lagi beberapa menit lagi.', 503);
        }

        return $free[array_rand($free)];
    }

    private function releaseHeldAmounts(): void
    {
        Order::whereNotNull('payable_key')
            ->whereNotIn('status', [OrderStatus::PendingPayment->value, OrderStatus::PaymentReview->value])
            ->where('expires_at', '<', now()->subMinutes(config('kopiom.order.amount_hold_minutes')))
            ->update(['payable_key' => null]);
    }

    private function readableCode(int $length): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // tanpa 0/O/1/I/L

        return implode('', array_map(fn () => $alphabet[random_int(0, strlen($alphabet) - 1)], range(1, $length)));
    }
}
