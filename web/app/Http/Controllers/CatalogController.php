<?php

namespace App\Http\Controllers;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(): View
    {
        $items = $this->pricedVariants()
            ->orderBy('p.name')
            ->orderBy('v.weight_grams')
            ->orderBy('v.variant_id')
            ->paginate(24);
        $items->getCollection()->transform(function ($item) {
            $weight = (string) $item->weight_grams;
            $item->formatted_weight = str_contains($weight, '.')
                ? rtrim(rtrim($weight, '0'), '.')
                : $weight;

            return $item;
        });

        return view('storefront.catalog', ['items' => $items]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['required', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'submission_key' => ['required', 'uuid'],
        ]);

        try {
            $reference = DB::transaction(function () use ($data): string {
                $reference = 'ORD-'.Str::uuid();

                $orderId = DB::table('customer_orders')->insertGetId([
                    'order_reference' => $reference,
                    'submission_key' => $data['submission_key'],
                    'customer_name' => $data['customer_name'],
                    'customer_phone' => $data['customer_phone'],
                    'status' => 'SUBMITTED',
                    'submitted_at' => now(),
                ], 'order_id');

                $item = $this->pricedVariants()
                    ->where('v.variant_id', $data['variant_id'])
                    ->first();

                if ($item === null) {
                    throw ValidationException::withMessages([
                        'variant_id' => 'This item is no longer available to order.',
                    ]);
                }

                DB::table('customer_order_lines')->insert([
                    'order_id' => $orderId,
                    'variant_id' => $item->variant_id,
                    'quantity_ordered' => $data['quantity'],
                    'selling_unit_price' => $item->unit_price,
                ]);

                return $reference;
            });
        } catch (UniqueConstraintViolationException $exception) {
            $existing = DB::table('customer_orders as o')
                ->join('customer_order_lines as l', 'l.order_id', '=', 'o.order_id')
                ->where('o.submission_key', $data['submission_key'])
                ->select(
                    'o.order_reference',
                    'o.customer_name',
                    'o.customer_phone',
                    'l.variant_id',
                    'l.quantity_ordered',
                )
                ->first();

            if ($existing === null) {
                throw $exception;
            }

            if (
                $existing->customer_name !== $data['customer_name']
                || $existing->customer_phone !== $data['customer_phone']
                || (string) $existing->variant_id !== (string) $data['variant_id']
                || (int) $existing->quantity_ordered !== (int) $data['quantity']
            ) {
                throw ValidationException::withMessages([
                    'submission_key' => 'This form was already submitted. Please use the new form.',
                ]);
            }

            $reference = $existing->order_reference;
        }

        return redirect()
            ->route('catalog.index')
            ->with('order_reference', $reference);
    }

    private function pricedVariants(): Builder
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
            ->select('v.variant_id', 'p.name', 'v.weight_grams', 'rp.unit_price');
    }
}
