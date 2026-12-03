<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(): View
    {
        $currentPrices = DB::table('retail_prices')
            ->select('variant_id')
            ->selectRaw('MAX(effective_from) AS effective_from')
            ->where('effective_from', '<=', now())
            ->groupBy('variant_id');

        $items = DB::table('products as p')
            ->join('product_variants as v', 'v.product_id', '=', 'p.product_id')
            ->joinSub($currentPrices, 'current_prices', function ($join) {
                $join->on('current_prices.variant_id', '=', 'v.variant_id');
            })
            ->join('retail_prices as rp', function ($join) {
                $join->on('rp.variant_id', '=', 'current_prices.variant_id')
                    ->on('rp.effective_from', '=', 'current_prices.effective_from');
            })
            ->where('p.is_active', true)
            ->select('p.name', 'v.weight_grams', 'rp.unit_price')
            ->orderBy('p.name')
            ->orderBy('v.weight_grams')
            ->orderBy('v.variant_id')
            ->paginate(24);

        return view('storefront.catalog', ['items' => $items]);
    }
}