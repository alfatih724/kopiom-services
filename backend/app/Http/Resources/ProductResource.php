<?php

namespace App\Http\Resources;

use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Product */
class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->only([
                'id', 'slug', 'name', 'description', 'price', 'category_id', 'subcategory_id', 'is_available', 'is_active',
            ]),
            'visual' => [...$this->visual, 'vessel' => $this->category?->vessel ?? 'cup'],
            'option_group_ids' => $this->optionGroups->pluck('id'),
        ];
    }
}
