<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function update(Request $request, Product $product): ProductResource
    {
        $product->update($request->validate([
            'is_available' => ['sometimes', 'boolean'],
            'price' => ['sometimes', 'integer', 'between:1000,10000000'],
        ]));

        return new ProductResource($product);
    }
}
