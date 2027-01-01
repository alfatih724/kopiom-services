<?php

namespace App\Http\Resources;

use App\Models\OptionGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin OptionGroup */
class OptionGroupResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only(['id', 'name', 'is_required', 'max_select', 'is_active']),
            'note' => $this->when($request->is('api/admin/*'), $this->note),
            'options' => $this->options->map->only(['id', 'name', 'price', 'is_default', 'is_active']),
        ];
    }
}
