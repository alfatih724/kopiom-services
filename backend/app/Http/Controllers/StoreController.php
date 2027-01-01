<?php

namespace App\Http\Controllers;

use App\Http\Resources\ProductResource;
use App\Models\Product;

class StoreController extends Controller
{
    public function __invoke(): array
    {
        return [
            'store' => config('kopiom.store'),
            'couriers' => config('kopiom.couriers'),
            'products' => ProductResource::collection(Product::orderBy('sort')->get()),
        ];
    }
}
