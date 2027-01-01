<?php

namespace App\Http\Controllers;

use App\Http\Resources\OptionGroupResource;
use App\Http\Resources\ProductResource;
use App\Models\Category;
use App\Models\Courier;
use App\Models\OptionGroup;
use App\Models\Product;
use App\Models\Subcategory;
use App\Services\StoreSettings;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class StoreController extends Controller
{
    public const CACHE_KEY = 'store-menu';

    private const CACHE_SECONDS = 600;

    /** Dibaca di setiap kunjungan, jadi disimpan sebagai JSON jadi. Dibuang oleh FlushStoreCache. */
    public function __invoke(StoreSettings $settings): Response
    {
        $json = Cache::remember(self::CACHE_KEY, self::CACHE_SECONDS, fn () => response()->json($this->menu($settings))->getContent());

        return response($json, 200, ['Content-Type' => 'application/json']);
    }

    /** Semua yang dibutuhkan halaman pelanggan; hanya master yang aktif. */
    private function menu(StoreSettings $settings): array
    {
        $active = fn ($query) => $query->where('is_active', true)->orderBy('sort')->orderBy('id');

        return [
            'store' => $settings->only(StoreSettings::PUBLIC),
            'couriers' => $active(Courier::query())->get(['code', 'name', 'service', 'url']),
            'categories' => $active(Category::query())->get(['id', 'name']),
            'subcategories' => $active(Subcategory::query())->get(['id', 'name']),
            'option_groups' => OptionGroupResource::collection(
                $active(OptionGroup::query())->with(['options' => fn ($q) => $q->where('is_active', true)])->get()
            ),
            'products' => ProductResource::collection(
                Product::listed()->with('category', 'optionGroups')->orderBy('sort')->orderBy('id')->get()
            ),
        ];
    }
}
