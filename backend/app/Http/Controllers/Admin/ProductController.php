<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\OrderException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ProductResource;
use App\Models\OrderItem;
use App\Models\Product;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    private const HEX = 'regex:/^#[0-9a-fA-F]{6}$/';

    public function store(Request $request): JsonResponse
    {
        $product = new Product(['sort' => (int) Product::max('sort') + 1, 'is_available' => true]);

        return (new ProductResource($this->save($request, $product)))->response()->setStatusCode(201);
    }

    public function update(Request $request, Product $product): ProductResource
    {
        return new ProductResource($this->save($request, $product));
    }

    /** Satu-satunya perubahan menu yang boleh dilakukan kasir. */
    public function stock(Request $request, Product $product): ProductResource
    {
        $product->update($request->validate(['is_available' => ['required', 'boolean']]));

        return new ProductResource($product->load('category', 'optionGroups'));
    }

    public function destroy(Product $product): Response
    {
        if (OrderItem::where('product_id', $product->id)->exists()) {
            throw new OrderException("{$product->name} sudah pernah dipesan, jadi tidak bisa dihapus. Sembunyikan saja dari menu.");
        }
        $product->delete();

        return response()->noContent();
    }

    private function save(Request $request, Product $product): Product
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'description' => ['nullable', 'string', 'max:160'],
            'price' => ['required', 'integer', 'between:1000,10000000'],
            'category_id' => ['required', Rule::exists('categories', 'id')],
            'subcategory_id' => ['required', Rule::exists('subcategories', 'id')],
            'is_active' => ['required', 'boolean'],
            'is_available' => ['required', 'boolean'],
            'option_group_ids' => ['present', 'array'],
            'option_group_ids.*' => ['integer', 'distinct', Rule::exists('option_groups', 'id')],
            'visual' => ['required', 'array'],
            'visual.word' => ['required', 'string', 'max:14'],
            'visual.backdrop' => ['required', self::HEX],
            'visual.layers' => ['required', 'array', 'between:1,4'],
            'visual.layers.*.color' => ['required', self::HEX],
            'visual.layers.*.height' => ['required', 'numeric', 'between:0.02,0.95'],
            'visual.marble' => ['required', 'numeric', 'between:0,1'],
            'visual.streak' => ['nullable', self::HEX],
            'visual.topping' => ['nullable', self::HEX],
            'visual.print' => ['required', Rule::in(['gelap', 'emas'])],
        ]);
        if (array_sum(array_column($data['visual']['layers'], 'height')) > 0.951) {
            throw ValidationException::withMessages(['visual.layers' => 'Jumlah tinggi lapisan melebihi cup. Kurangi salah satunya.']);
        }

        return DB::transaction(function () use ($product, $data) {
            $product->fill([...collect($data)->except('option_group_ids')->all(), 'description' => $data['description'] ?? '']);
            $product->slug ??= $this->slug($data['name']);
            $product->save();
            $product->optionGroups()->sync($data['option_group_ids']);

            return $product->load('category', 'optionGroups');
        });
    }

    private function slug(string $name): string
    {
        $base = Str::slug($name) ?: 'menu';
        $slug = $base;
        for ($n = 2; Product::where('slug', $slug)->exists(); $n++) {
            $slug = "{$base}-{$n}";
        }

        return $slug;
    }
}
