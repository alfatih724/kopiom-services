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
        return $this->only([
            'id', 'slug', 'name', 'description', 'category', 'price', 'temps', 'has_sugar', 'visual', 'addons', 'is_available',
        ]);
    }
}
