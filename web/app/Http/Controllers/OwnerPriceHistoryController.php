<?php

namespace App\Http\Controllers;

use App\Support\AccountAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OwnerPriceHistoryController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless(AccountAccess::allows($request->user(), 'BUSINESS_OWNER'), 403);
        $filters = $request->validate([
            'product' => ['nullable', 'string', 'max:150'],
            'variant_id' => ['nullable', 'integer', 'min:1'],
            'supplier_id' => ['nullable', 'integer', 'min:1'],
            'category' => ['nullable', Rule::in(['retail', 'supplier', 'negotiated'])],
            'start' => ['nullable', 'date_format:Y-m-d'],
            'end' => ['nullable', 'date_format:Y-m-d', Rule::when($request->filled('start'), 'after_or_equal:start')],
            'view' => ['nullable', Rule::in(['timeline', 'daily'])],
        ]);
        $category = $filters['category'] ?? null;
        $daily = ($filters['view'] ?? null) === 'daily';
        $today = now('Asia/Colombo')->toDateString();
        $start = isset($filters['start']) || $daily ? $this->businessDay($filters['start'] ?? $filters['end'] ?? $today) : null;
        $end = isset($filters['end']) || $daily ? $this->businessDay($filters['end'] ?? $filters['start'] ?? $today) : null;
        $query = $this->filteredPrices($filters);
        $records = null;
        $days = null;

        if (! $daily) {
            $records = $this->between($query, $start, $end)
                ->orderByDesc('effective_at')->orderByDesc('category')->orderByDesc('record_id')
                ->paginate(25)->withQueryString();
        } elseif ($category && isset($filters['variant_id']) && ($category !== 'supplier' || isset($filters['supplier_id']))) {
            $days = $this->dailyPrices($query, $request, $start, $end, $category === 'negotiated');
        }

        $variants = DB::table('product_variants as variant')->join('products as product', 'product.product_id', '=', 'variant.product_id')
            ->orderBy('product.name')->orderBy('variant.weight_grams')
            ->get(['variant.variant_id', 'product.name', 'variant.weight_grams', 'variant.sku']);
        $suppliers = DB::table('suppliers')->orderBy('name')->get(['supplier_id', 'name']);

        return view('owner.price-history', compact('filters', 'daily', 'records', 'days', 'variants', 'suppliers'));
    }

    private function businessDay(string $date): Carbon
    {
        return Carbon::parse($date, 'Asia/Colombo')->startOfDay();
    }

    private function utc(Carbon $date): string
    {
        return $date->copy()->utc()->format('Y-m-d H:i:s');
    }

    private function between(Builder $query, ?Carbon $start, ?Carbon $end): Builder
    {
        return $query->when($start, fn ($q) => $q->where('effective_at', '>=', $this->utc($start)))
            ->when($end, fn ($q) => $q->where('effective_at', '<', $this->utc($end->copy()->addDay())));
    }

    private function dailyPrices(Builder $query, Request $request, Carbon $start, Carbon $end, bool $negotiated): LengthAwarePaginator
    {
        $count = max(0, (int) $start->diffInDays($end, false) + 1);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $days = collect();
        $first = $start->copy()->addDays(($page - 1) * 7);
        $last = $first->copy()->addDays(6)->min($end);
        if ($first->lte($last)) {
            $carry = $negotiated ? null : (clone $query)->where('effective_at', '<', $this->utc($first))
                ->orderByDesc('effective_at')->orderByDesc('record_id')->first()?->new_price;
            $changes = $this->between(clone $query, $first, $last)->orderBy('effective_at')->orderBy('record_id')
                ->get()->groupBy(fn ($row) => Carbon::parse($row->effective_at, 'UTC')->timezone('Asia/Colombo')->toDateString());

            for ($day = $first->copy(); $day->lte($last); $day->addDay()) {
                $date = $day->toDateString();
                $values = $changes->get($date, collect());
                $lastPrice = $negotiated ? null : ($values->last()?->new_price ?? $carry);
                $atMidnight = $values->last(fn ($row) => Carbon::parse($row->effective_at, 'UTC')->eq($day));
                $days->push(['date' => $date, 'opening' => $negotiated ? null : ($atMidnight?->new_price ?? $carry), 'closing' => $lastPrice, 'changes' => $values]);
                $carry = $lastPrice;
            }
        }

        return new LengthAwarePaginator($days, $count, 7, $page, ['path' => $request->url(), 'query' => $request->query()]);
    }

    private function filteredPrices(array $filters): Builder
    {
        $category = $filters['category'] ?? null;
        $sources = match ($category) {
            'retail' => [$this->retail()],
            'supplier' => [$this->supplier()],
            'negotiated' => [$this->negotiated()],
            default => [$this->retail(), $this->supplier(), $this->negotiated()],
        };
        $union = array_shift($sources);
        foreach ($sources as $source) {
            $union->unionAll($source);
        }

        return DB::query()->fromSub($union, 'base_prices')
            ->join('product_variants as variant', 'variant.variant_id', '=', 'base_prices.variant_id')
            ->join('products as product', 'product.product_id', '=', 'variant.product_id')
            ->leftJoin('suppliers as supplier', 'supplier.supplier_id', '=', 'base_prices.supplier_id')
            ->leftJoin('users as actor', 'actor.user_id', '=', 'base_prices.actor_id')
            ->when(isset($filters['product']), fn ($q) => $q->where('product.name', 'like', '%'.$filters['product'].'%'))
            ->when(isset($filters['variant_id']), fn ($q) => $q->where('base_prices.variant_id', $filters['variant_id']))
            ->when(isset($filters['supplier_id']), fn ($q) => $q->where('base_prices.supplier_id', $filters['supplier_id']))
            ->select('base_prices.*', 'product.name as product_name', 'variant.weight_grams', 'supplier.name as supplier_name', 'actor.email as actor_email');
    }

    private function retail(): Builder
    {
        return DB::table('retail_prices as price')
            ->selectRaw("price.retail_price_id as record_id, price.variant_id, NULL as supplier_id, price.set_by as actor_id,
                price.effective_from as effective_at, price.recorded_at, price.unit_price as new_price,
                'retail' as category, NULL as note, NULL as order_id, NULL as source")
            ->selectSub(DB::table('retail_prices as prior')->select('prior.unit_price')
                ->whereColumn('prior.variant_id', 'price.variant_id')->whereColumn('prior.effective_from', '<', 'price.effective_from')
                ->orderByDesc('prior.effective_from')->limit(1), 'previous_price');
    }

    private function supplier(): Builder
    {
        return DB::table('supplier_offer_prices as price')->join('supplier_offers as offer', 'offer.offer_id', '=', 'price.offer_id')
            ->selectRaw("price.id as record_id, offer.variant_id, offer.supplier_id, price.recorded_by as actor_id,
                price.effective_from as effective_at, price.recorded_at, price.unit_cost as new_price,
                'supplier' as category, NULL as note, NULL as order_id, price.source")
            ->selectSub(DB::table('supplier_offer_prices as prior')->select('prior.unit_cost')
                ->whereColumn('prior.offer_id', 'price.offer_id')->whereColumn('prior.effective_from', '<', 'price.effective_from')
                ->orderByDesc('prior.effective_from')->limit(1), 'previous_price');
    }

    private function negotiated(): Builder
    {
        return DB::table('supplier_allocations as allocation')
            ->join('purchase_lines as purchase', 'purchase.purchase_line_id', '=', 'allocation.purchase_line_id')
            ->join('supplier_offers as offer', 'offer.offer_id', '=', 'allocation.offer_id')
            ->join('customer_order_lines as line', 'line.order_line_id', '=', 'allocation.order_line_id')
            ->where('allocation.pricing_method', 'NEGOTIATED')->whereNotNull('allocation.confirmed_at')
            ->selectRaw("allocation.id as record_id, offer.variant_id, offer.supplier_id, allocation.changed_by as actor_id,
                allocation.confirmed_at as effective_at, allocation.confirmed_at as recorded_at, purchase.agreed_unit_cost as new_price,
                'negotiated' as category, allocation.negotiation_note as note, line.order_id, allocation.status as source,
                allocation.reviewed_cost_minor / 100.00 as previous_price");
    }
}
