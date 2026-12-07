<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OwnerInventoryController extends Controller
{
    public function index(Request $request): View
    {
        $owner = $request->user();
        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        $filters = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1', 'exists:outlets,outlet_id'],
        ]);
        $selectedOutletId = isset($filters['outlet_id']) ? (int) $filters['outlet_id'] : null;

        $outlets = DB::table('outlets')
            ->orderBy('outlet_name')
            ->orderBy('outlet_id')
            ->get(['outlet_id', 'outlet_name']);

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
            ->leftJoinSub($activeReservations, 'ar', function ($join) {
                $join->on('ar.batch_id', '=', 'b.batch_id');
            })
            ->select([
                'o.outlet_id',
                'o.outlet_name',
                'pv.variant_id',
                'p.name as product_name',
                'pv.weight_grams',
                'b.batch_id',
                'b.expiry_date',
                'b.quantity_remaining as on_hand_quantity',
                DB::raw('COALESCE(ar.active_reserved_quantity, 0) AS active_reserved_quantity'),
            ])
            ->selectRaw(
                'CASE WHEN b.expiry_date >= ? THEN CASE WHEN b.quantity_remaining - COALESCE(ar.active_reserved_quantity, 0) > 0 THEN b.quantity_remaining - COALESCE(ar.active_reserved_quantity, 0) ELSE 0 END ELSE 0 END AS available_quantity',
                [today()->toDateString()],
            )
            ->orderBy('o.outlet_name')
            ->orderBy('o.outlet_id')
            ->orderBy('p.name')
            ->orderBy('pv.weight_grams')
            ->orderBy('pv.variant_id')
            ->orderBy('b.expiry_date')
            ->orderBy('b.batch_id');

        if ($selectedOutletId !== null) {
            $batchQuery->where('o.outlet_id', $selectedOutletId);
        }

        $inventoryByOutlet = $batchQuery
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

        return view('owner.inventory', [
            'outlets' => $outlets,
            'selectedOutletId' => $selectedOutletId,
            'inventoryByOutlet' => $inventoryByOutlet,
        ]);
    }
}
