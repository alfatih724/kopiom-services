<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\OrderException;
use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Courier;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subcategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Kategori, sub kategori, dan kurir: master sederhana dengan aturan yang sama. */
class MasterController extends Controller
{
    private const MODELS = [
        'categories' => Category::class,
        'subcategories' => Subcategory::class,
        'couriers' => Courier::class,
    ];

    public function store(Request $request, string $type): JsonResponse
    {
        $class = self::MODELS[$type];
        $data = $this->validated($request, $type);
        if ($type === 'couriers') {
            $data['code'] = $this->courierCode($data['name']);
        }

        return response()->json($class::create([...$data, 'sort' => (int) $class::max('sort') + 1]), 201);
    }

    public function update(Request $request, string $type, int $id): Model
    {
        $row = (self::MODELS[$type])::findOrFail($id);
        $row->update($this->validated($request, $type, $id));

        return $row;
    }

    public function destroy(string $type, int $id): Response
    {
        $row = (self::MODELS[$type])::findOrFail($id);
        $used = match ($type) {
            'categories' => Product::where('category_id', $id)->count().' produk',
            'subcategories' => Product::where('subcategory_id', $id)->count().' produk',
            'couriers' => Order::where('courier_code', $row->code)->count().' pesanan',
        };
        if ((int) $used > 0) {
            throw new OrderException("{$row->name} masih dipakai {$used}. Nonaktifkan saja supaya tidak tampil.");
        }
        $row->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, string $type, ?int $id = null): array
    {
        $table = (new (self::MODELS[$type]))->getTable();

        return $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique($table)->ignore($id)],
            'is_active' => ['required', 'boolean'],
            ...match ($type) {
                'categories' => ['vessel' => ['required', Rule::in(['cup', 'botol-kecil', 'botol'])]],
                'couriers' => ['service' => ['nullable', 'string', 'max:40'], 'url' => ['nullable', 'string', 'max:255', 'url:https']],
                default => [],
            },
        ]);
    }

    private function courierCode(string $name): string
    {
        $base = substr(Str::slug($name) ?: 'kurir', 0, 15);
        $code = $base;
        for ($n = 2; Courier::where('code', $code)->exists(); $n++) {
            $code = "{$base}-{$n}";
        }

        return $code;
    }
}
