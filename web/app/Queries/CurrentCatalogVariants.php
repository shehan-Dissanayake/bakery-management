<?php

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CurrentCatalogVariants
{
    public static function menu(): Builder
    {
        $variants = self::query();

        return Schema::hasColumn('products', 'is_on_menu')
            ? $variants->where('p.is_on_menu', true)
            : $variants;
    }

    public static function query(): Builder
    {
        $currentPrices = DB::table('retail_prices')
            ->select('variant_id')
            ->selectRaw('MAX(effective_from) AS effective_from')
            ->where('effective_from', '<=', now()->format('Y-m-d H:i:s.u'))
            ->groupBy('variant_id');

        return DB::table('products as p')
            ->join('product_variants as v', 'v.product_id', '=', 'p.product_id')
            ->joinSub($currentPrices, 'current_prices', function ($join) {
                $join->on('current_prices.variant_id', '=', 'v.variant_id');
            })
            ->join('retail_prices as rp', function ($join) {
                $join->on('rp.variant_id', '=', 'current_prices.variant_id')
                    ->on('rp.effective_from', '=', 'current_prices.effective_from');
            })
            ->where('p.is_active', true)
            ->select([
                'v.variant_id',
                'p.product_id',
                'p.name',
                'p.name as product_name',
                'v.weight_grams',
                'rp.unit_price',
            ]);
    }
}
