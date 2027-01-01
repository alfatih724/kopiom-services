<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OptionGroupResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Courier;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\Subcategory;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

class CatalogController extends Controller
{
    private const SORTABLE = [
        'products' => Product::class,
        'categories' => Category::class,
        'subcategories' => Subcategory::class,
        'option-groups' => OptionGroup::class,
        'couriers' => Courier::class,
    ];

    /** Semua master, termasuk yang disembunyikan. */
    public function index(): array
    {
        $sorted = fn ($query) => $query->orderBy('sort')->orderBy('id');

        return [
            'categories' => $sorted(Category::query())->get(['id', 'name', 'vessel', 'is_active']),
            'subcategories' => $sorted(Subcategory::query())->get(['id', 'name', 'is_active']),
            'couriers' => $sorted(Courier::query())->get(['id', 'code', 'name', 'service', 'url', 'is_active']),
            'option_groups' => OptionGroupResource::collection($sorted(OptionGroup::query())->with('options')->get()),
            'products' => ProductResource::collection($sorted(Product::query())->with('category', 'optionGroups')->get()),
        ];
    }

    public function reorder(Request $request, string $type): Response
    {
        abort_unless(isset(self::SORTABLE[$type]), 404);
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer', 'distinct']])['ids'];

        DB::transaction(function () use ($type, $ids) {
            foreach ($ids as $position => $id) {
                (self::SORTABLE[$type])::whereKey($id)->update(['sort' => $position]);
            }
        });

        return response()->noContent();
    }
}
