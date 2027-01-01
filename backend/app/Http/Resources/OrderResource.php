<?php

namespace App\Http\Resources;

use App\Services\QrisService;
use App\Services\Realtime;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Tampilan untuk pelanggan pemegang token. @mixin \App\Models\Order */
class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only([
                'token', 'code', 'customer_name', 'fulfilment', 'courier_code', 'driver_name', 'driver_plate', 'tracking_url',
                'note', 'subtotal', 'unique_discount', 'total', 'qris_payload', 'pickup_code', 'payer_name',
            ]),
            'status' => $this->status->value,
            'courier_name' => $this->courier?->name,
            'items' => $this->items->map->only(['id', 'name', 'price', 'qty', 'options']),
            'expires_at' => $this->expires_at->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
            'is_demo_payment' => app(QrisService::class)->isDemo(),
            'stream_ticket' => app(Realtime::class)->ticket($this->channel()),
        ];
    }
}
