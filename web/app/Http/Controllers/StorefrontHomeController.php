<?php

namespace App\Http\Controllers;

use App\Queries\CurrentCatalogVariants;
use Illuminate\View\View;

class StorefrontHomeController extends Controller
{
    public function index(): View
    {
        $items = CurrentCatalogVariants::query()
            ->orderBy('p.name')
            ->orderBy('v.weight_grams')
            ->orderBy('v.variant_id')
            ->limit(4)
            ->get()
            ->map(function ($item): object {
                $weight = (string) $item->weight_grams;
                $item->formatted_weight = str_contains($weight, '.')
                    ? rtrim(rtrim($weight, '0'), '.')
                    : $weight;

                return $item;
            });

        return view('welcome', [
            'brandName' => config('app.name') === 'Laravel' ? 'The Flour Room' : config('app.name'),
            'items' => $items,
            'cartCount' => array_sum(session('customer_cart', [])),
        ]);
    }
}
