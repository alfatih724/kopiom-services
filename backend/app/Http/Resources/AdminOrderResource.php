<?php

namespace App\Http\Resources;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Order */
class AdminOrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        // pickup_code sengaja tidak dikirim: kasir harus menanyakannya ke kurir.
        // token hanya untuk tautan di pesan WhatsApp ke pelanggan.
        return [
            ...$this->only([
                'id', 'token', 'code', 'wa_notified_status', 'customer_name', 'customer_phone', 'fulfilment', 'courier_code', 'driver_name',
                'driver_plate', 'tracking_url', 'note', 'subtotal', 'total', 'payer_name',
            ]),
            'status' => $this->status->value,
            'courier_name' => $this->courier?->name,
            'items' => $this->items->map->only(['id', 'name', 'price', 'qty', 'options']),
            'created_at' => $this->created_at->toIso8601String(),
            'paid_at' => $this->paid_at?->toIso8601String(),
        ];
    }
}
