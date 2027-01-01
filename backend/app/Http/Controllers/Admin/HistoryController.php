<?php

namespace App\Http\Controllers\Admin;

use App\Enums\OrderStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\AdminOrderResource;
use App\Models\Order;
use App\Models\OrderItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class HistoryController extends Controller
{
    private const PER_PAGE = 25;

    /** Penjualan dihitung dari pesanan yang sudah dibayar dan tidak dibatalkan. */
    public function __invoke(Request $request): array
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d'],
            'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from'],
            'status' => ['nullable', Rule::enum(OrderStatus::class)],
            'q' => ['nullable', 'string', 'max:60'],
        ]);
        $zone = config('kopiom.timezone');
        $range = [
            Carbon::parse($data['from'], $zone)->startOfDay()->utc(),
            Carbon::parse($data['to'], $zone)->endOfDay()->utc(),
        ];
        $sold = fn (Builder $q) => $q->whereBetween('orders.created_at', $range)
            ->whereNotNull('paid_at')->where('status', '!=', OrderStatus::Cancelled->value);

        $q = mb_strtolower($data['q'] ?? '');
        $page = Order::with('items', 'courier')->whereBetween('created_at', $range)
            ->when($data['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($q !== '', fn ($query) => $query->where(fn ($w) => $w
                ->whereRaw('lower(code) like ?', ["%{$q}%"])
                ->orWhereRaw('lower(customer_name) like ?', ["%{$q}%"])
                ->orWhere('customer_phone', 'like', "%{$q}%")))
            ->latest('id')->paginate(self::PER_PAGE);

        return [
            'summary' => [
                'orders' => $sold(Order::query())->count(),
                'revenue' => (int) $sold(Order::query())->sum('total'),
                'items' => (int) OrderItem::whereHas('order', $sold)->sum('qty'),
            ],
            'top' => OrderItem::whereHas('order', $sold)
                ->select('name', DB::raw('sum(qty) as qty'), DB::raw('sum(qty * price) as amount'))
                ->groupBy('name')->orderByDesc('qty')->orderBy('name')->limit(8)->get()
                ->map(fn ($r) => ['name' => $r->name, 'qty' => (int) $r->qty, 'amount' => (int) $r->amount]),
            'orders' => AdminOrderResource::collection($page->items()),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
            'found' => $page->total(),
        ];
    }
}
