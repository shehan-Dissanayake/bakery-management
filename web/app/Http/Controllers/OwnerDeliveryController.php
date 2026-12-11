<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class OwnerDeliveryController extends Controller
{
    public function index(Request $request): View
    {
        $id = $request->validate(['edit' => ['nullable', 'integer', 'min:1']])['edit'] ?? null;
        $methods = DB::table('delivery_methods')->orderBy('name')->get();
        $editing = $id === null ? null : $methods->firstWhere('id', $id);
        abort_if($id !== null && $editing === null, 404);
        $assignments = DB::table('delivery_method_variants')->get()->groupBy('delivery_method_id');

        return view('owner.delivery', [
            'methods' => $methods, 'editing' => $editing, 'assignments' => $assignments,
            'variants' => DB::table('product_variants as v')->join('products as p', 'p.product_id', '=', 'v.product_id')
                ->orderBy('p.name')->orderBy('v.weight_grams')->orderBy('v.variant_id')
                ->get(['v.variant_id', 'p.name', 'v.weight_grams', 'v.sku'])->keyBy('variant_id'),
        ]);
    }

    public function save(Request $request, ?int $method = null): RedirectResponse
    {
        $uniqueName = Rule::unique('delivery_methods', 'name');
        if ($method !== null) {
            $uniqueName->ignore($method);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120', $uniqueName],
            'description' => ['nullable', 'string', 'max:500'],
            'price' => ['required', 'decimal:0,2', 'min:0', 'max:999999.99'],
            'is_active' => ['required', 'boolean'],
            'variants' => ['nullable', 'array'],
            'variants.*' => ['integer', 'distinct', 'exists:product_variants,variant_id'],
        ]);
        [$whole, $fraction] = array_pad(explode('.', (string) $data['price'], 2), 2, '');
        $id = DB::transaction(function () use ($data, $method, $whole, $fraction): int {
            $values = [
                'name' => $data['name'], 'description' => $data['description'] ?? null,
                'price_minor' => (int) $whole * 100 + (int) str_pad($fraction, 2, '0'),
                'is_active' => $data['is_active'],
            ];
            if ($method === null) {
                $method = DB::table('delivery_methods')->insertGetId($values);
            } else {
                $row = DB::table('delivery_methods')->where('id', $method);
                abort_if((clone $row)->lockForUpdate()->first() === null, 404);
                $row->update($values);
                DB::table('delivery_method_variants')->where('delivery_method_id', $method)->delete();
            }
            $variants = array_map(fn ($variant) => [
                'delivery_method_id' => $method, 'variant_id' => $variant,
            ], $data['variants'] ?? []);
            if ($variants !== []) {
                DB::table('delivery_method_variants')->insert($variants);
            }

            return $method;
        }, 3);

        return redirect()->route('owner.delivery', ['edit' => $id])->with('status', 'Delivery method saved.');
    }
}
