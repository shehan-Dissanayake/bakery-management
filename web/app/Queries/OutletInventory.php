<?php

namespace App\Queries;

use Illuminate\Database\Query\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OutletInventory
{
    public static function summary(?int $outletId, string $search): LengthAwarePaginator
    {
        $batches = self::batchQuery($outletId);

        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $batches->whereRaw("(LOWER(p.name) LIKE ? ESCAPE '!' OR LOWER(pv.sku) LIKE ? ESCAPE '!')", [$pattern, $pattern]);
        }

        $columns = ['outlet_id', 'outlet_name', 'variant_id', 'product_name', 'weight_grams', 'sku'];

        return DB::query()->fromSub($batches, 'inventory')
            ->select($columns)
            ->selectRaw('SUM(on_hand_quantity) AS on_hand_quantity')
            ->selectRaw('SUM(active_reserved_quantity) AS active_reserved_quantity')
            ->selectRaw('SUM(available_quantity) AS available_quantity')
            ->groupBy($columns)
            ->orderBy('outlet_name')
            ->orderBy('outlet_id')
            ->orderBy('product_name')
            ->orderBy('weight_grams')
            ->orderBy('variant_id')
            ->paginate(20);
    }

    public static function batches(int $outletId, int $variantId): Collection
    {
        return self::batchQuery($outletId)
            ->where('pv.variant_id', $variantId)
            ->orderBy('b.expiry_date')
            ->orderBy('b.batch_id')
            ->get();
    }

    private static function batchQuery(?int $outletId): Builder
    {
        $activeReservations = DB::table('stock_reservations')
            ->select('batch_id')
            ->selectRaw('SUM(quantity_reserved) AS active_reserved_quantity')
            ->where('status', 'ACTIVE')
            ->groupBy('batch_id');

        $batchQuery = DB::table('stock_batches as b')
            ->join('purchase_lines as pl', 'pl.purchase_line_id', '=', 'b.purchase_line_id')
            ->join('purchases as pu', 'pu.purchase_id', '=', 'pl.purchase_id')
            ->join('outlets as o', 'o.outlet_id', '=', 'pu.receiving_outlet_id')
            ->join('supplier_offers as so', 'so.offer_id', '=', 'pl.offer_id')
            ->join('product_variants as pv', 'pv.variant_id', '=', 'so.variant_id')
            ->join('products as p', 'p.product_id', '=', 'pv.product_id')
            ->leftJoinSub($activeReservations, 'ar', function ($join): void {
                $join->on('ar.batch_id', '=', 'b.batch_id');
            })
            ->select([
                'o.outlet_id',
                'o.outlet_name',
                'o.is_active as outlet_is_active',
                'pv.variant_id',
                'p.name as product_name',
                'pv.weight_grams',
                'pv.sku',
                'b.batch_id',
                'b.expiry_date',
                'b.quantity_remaining as on_hand_quantity',
                DB::raw('COALESCE(ar.active_reserved_quantity, 0) AS active_reserved_quantity'),
            ])
            ->selectRaw(
                'CASE WHEN b.expiry_date >= ? AND b.quantity_remaining > COALESCE(ar.active_reserved_quantity, 0) THEN b.quantity_remaining - COALESCE(ar.active_reserved_quantity, 0) ELSE 0 END AS available_quantity',
                [today()->toDateString()],
            );

        return $batchQuery->when($outletId !== null, fn (Builder $query) => $query->where('o.outlet_id', $outletId));
    }

    public static function byOutlet(?int $outletId = null): Collection
    {
        return self::batchQuery($outletId)
            ->orderBy('o.outlet_name')
            ->orderBy('o.outlet_id')
            ->orderBy('p.name')
            ->orderBy('pv.weight_grams')
            ->orderBy('pv.variant_id')
            ->orderBy('b.expiry_date')
            ->orderBy('b.batch_id')
            ->get()
            ->groupBy('outlet_id')
            ->map(function ($outletBatches) {
                $variants = $outletBatches
                    ->groupBy('variant_id')
                    ->map(function ($variantBatches) {
                        $variant = $variantBatches->first();

                        return (object) [
                            'product_name' => $variant->product_name,
                            'weight_grams' => number_format((float) $variant->weight_grams, 3, '.', ''),
                            'batches' => $variantBatches,
                            'on_hand_quantity' => $variantBatches->sum(fn ($batch) => (int) $batch->on_hand_quantity),
                            'active_reserved_quantity' => $variantBatches->sum(fn ($batch) => (int) $batch->active_reserved_quantity),
                            'available_quantity' => $variantBatches->sum(fn ($batch) => (int) $batch->available_quantity),
                        ];
                    });

                return (object) [
                    'outlet_name' => $outletBatches->first()->outlet_name,
                    'variants' => $variants,
                ];
            });
    }
}
