<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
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

        $variants = $this->activeCatalogVariants()
            ->leftJoin('supplier_offers as own_offer', function ($join) use ($supplier) {
                $join->on('own_offer.variant_id', '=', 'v.variant_id')
                    ->where('own_offer.supplier_id', $supplier->supplier_id);
            })
            ->addSelect([
                'own_offer.offer_id as own_offer_id',
                'own_offer.unit_cost as own_unit_cost',
                'own_offer.is_active as own_offer_is_active',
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

        if (! $this->activeCatalogVariants()->where('v.variant_id', $variantId)->exists()) {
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
        abort_unless(
            $user !== null
                && $user->role === 'SUPPLIER'
                && $user->is_active
                && $user->supplier_id !== null,
            403,
        );

        $supplier = DB::table('suppliers')
            ->where('supplier_id', $user->supplier_id)
            ->where('is_active', true)
            ->first(['supplier_id', 'name']);

        abort_unless($supplier !== null, 403);

        return $supplier;
    }

    private function activeCatalogVariants(): Builder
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
                'p.name as product_name',
                'v.weight_grams',
            ]);
    }

    private function normalizeUnitCost(string $unitCost): string
    {
        [$whole, $fraction] = array_pad(explode('.', $unitCost, 2), 2, '');
        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 2, '0');
    }
}
