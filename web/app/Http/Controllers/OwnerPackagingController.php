<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OwnerPackagingController extends Controller
{
    public function index(Request $request): View
    {
        $id = $request->validate(['edit' => ['nullable', 'integer', 'min:1']])['edit'] ?? null;
        $options = DB::table('packaging_options')->orderBy('kind')->orderBy('name')->get();
        $editing = $id === null ? null : $options->firstWhere('id', $id);
        abort_if($id !== null && $editing === null, 404);
        $variants = DB::table('product_variants as v')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->orderBy('p.name')->orderBy('v.weight_grams')->orderBy('v.variant_id')
            ->get(['v.variant_id', 'v.sku', 'v.weight_grams', 'p.name', 'p.is_active', 'p.is_on_menu'])
            ->keyBy('variant_id');
        $assignments = DB::table('packaging_variants')->get()->groupBy('packaging_option_id');

        return view('owner.packaging', [
            'options' => $options,
            'editing' => $editing,
            'compatibility' => $editing === null ? collect() : $assignments->get($editing->id, collect())->keyBy('variant_id'),
            'variants' => $variants,
            'assignments' => $assignments,
        ]);
    }

    public function save(Request $request, ?int $packaging = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', 'in:STANDARD,INDIVIDUAL,BULK'],
            'price' => ['required', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'capacity' => ['required', 'integer', 'between:1,65535'],
            'is_active' => ['required', 'boolean'],
            'variants' => ['nullable', 'array'],
            'variants.*' => ['integer', 'distinct', 'exists:product_variants,variant_id'],
            'capacities' => ['nullable', 'array'],
            'capacities.*' => ['nullable', 'integer', 'between:1,65535'],
        ]);
        [$whole, $fraction] = array_pad(explode('.', (string) $data['price'], 2), 2, '');
        $price = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
        if ($data['kind'] === 'STANDARD' && $price !== 0) {
            throw ValidationException::withMessages(['price' => 'Standard packaging must be free.']);
        }

        $id = DB::transaction(function () use ($data, $price, $packaging): int {
            $option = [
                'name' => $data['name'], 'kind' => $data['kind'], 'price_minor' => $price,
                'capacity' => $data['capacity'], 'is_active' => $data['is_active'],
            ];
            if ($packaging === null) {
                $id = DB::table('packaging_options')->insertGetId($option);
            } else {
                $id = $packaging;
                $query = DB::table('packaging_options')->where('id', $id);
                abort_if((clone $query)->lockForUpdate()->first() === null, 404);
                $query->update($option);
                DB::table('packaging_variants')->where('packaging_option_id', $id)->delete();
            }

            $variants = array_map(fn ($variant) => [
                'packaging_option_id' => $id,
                'variant_id' => $variant,
                'capacity' => $data['capacities'][$variant] ?? null,
            ], $data['variants'] ?? []);
            if ($variants !== []) {
                DB::table('packaging_variants')->insert($variants);
            }

            return $id;
        }, 3);

        return redirect()->route('owner.packaging', ['edit' => $id])->with('status', 'Packaging saved.');
    }
}
