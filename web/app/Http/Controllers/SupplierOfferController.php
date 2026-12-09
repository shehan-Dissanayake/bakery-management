<?php

namespace App\Http\Controllers;

use App\Queries\CurrentCatalogVariants;
use App\Support\AccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SupplierOfferController extends Controller
{
    public function index(Request $request): View
    {
        $supplier = $this->activeSupplier($request);

        $variants = CurrentCatalogVariants::query()
            ->leftJoin('supplier_offers as own_offer', function ($join) use ($supplier) {
                $join->on('own_offer.variant_id', '=', 'v.variant_id')
                    ->where('own_offer.supplier_id', $supplier->supplier_id);
            })
            ->addSelect([
                'own_offer.offer_id as own_offer_id',
                'own_offer.unit_cost as own_unit_cost',
                'own_offer.is_active as own_offer_is_active',
                'own_offer.updated_at as own_offer_updated_at',
            ])
            ->orderBy('p.name')
            ->orderBy('v.weight_grams')
            ->orderBy('v.variant_id')
            ->get()
            ->map(function ($variant) {
                $weight = (string) $variant->weight_grams;
                $variant->formatted_weight = str_contains($weight, '.')
                    ? rtrim(rtrim($weight, '0'), '.')
                    : $weight;
                $variant->formatted_unit_cost = $variant->own_unit_cost === null
                    ? null
                    : number_format((float) $variant->own_unit_cost, 2, '.', '');

                return $variant;
            });

        return view('supplier.offers', [
            'supplier' => $supplier,
            'variants' => $variants,
        ]);
    }

    public function purchases(Request $request): View
    {
        $supplier = $this->activeSupplier($request);

        $purchases = DB::table('purchases as pu')
            ->join('purchase_lines as pl', 'pl.purchase_id', '=', 'pu.purchase_id')
            ->join('supplier_offers as so', 'so.offer_id', '=', 'pl.offer_id')
            ->join('product_variants as v', 'v.variant_id', '=', 'so.variant_id')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->leftJoin('outlets as o', 'o.outlet_id', '=', 'pu.receiving_outlet_id')
            ->where('pu.supplier_id', $supplier->supplier_id)
            ->where('so.supplier_id', $supplier->supplier_id)
            ->select([
                'pu.purchase_id', 'pu.purchased_at', 'o.outlet_name', 'p.name as product_name',
                'v.weight_grams', 'pl.quantity_ordered', 'pl.agreed_unit_cost',
            ])
            ->selectSub(
                DB::table('stock_batches')
                    ->whereColumn('purchase_line_id', 'pl.purchase_line_id')
                    ->selectRaw('COALESCE(SUM(quantity_received), 0)'),
                'quantity_received',
            )
            ->orderByDesc('pu.purchased_at')
            ->orderByDesc('pl.purchase_line_id')
            ->paginate(20);

        return view('supplier.purchases', compact('supplier', 'purchases'));
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = $this->activeSupplier($request);
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'min:1'],
            'unit_cost' => [
                'required',
                'numeric',
                'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',
                'gt:0',
            ],
        ]);
        $variantId = (int) $data['variant_id'];

        if (! CurrentCatalogVariants::query()->where('v.variant_id', $variantId)->exists()) {
            throw ValidationException::withMessages([
                'variant_id' => 'Select an active catalog variant.',
            ]);
        }

        DB::table('supplier_offers')->upsert(
            [[
                'supplier_id' => $supplier->supplier_id,
                'variant_id' => $variantId,
                'unit_cost' => $this->normalizeUnitCost((string) $data['unit_cost']),
                'is_active' => true,
                'updated_at' => now(),
            ]],
            ['supplier_id', 'variant_id'],
            ['unit_cost', 'is_active', 'updated_at'],
        );

        return redirect()
            ->route('supplier.offers')
            ->with('status', 'Supplier offer saved.');
    }

    private function activeSupplier(Request $request): object
    {
        $user = $request->user();
        abort_unless(AccountAccess::allows($user, 'SUPPLIER'), 403);

        $supplier = DB::table('suppliers')
            ->where('supplier_id', $user->supplier_id)
            ->where('is_active', true)
            ->first(['supplier_id', 'name', 'contact_phone']);

        abort_unless($supplier !== null, 403);

        return $supplier;
    }

    private function normalizeUnitCost(string $unitCost): string
    {
        [$whole, $fraction] = array_pad(explode('.', $unitCost, 2), 2, '');
        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 2, '0');
    }
}
