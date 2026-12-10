<?php

namespace App\Http\Controllers;

use App\Queries\CurrentCatalogVariants;
use App\Support\MenuPhoto;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function index(): View
    {
        $items = CurrentCatalogVariants::menu()
            ->orderBy('p.name')
            ->orderBy('v.weight_grams')
            ->orderBy('v.variant_id')
            ->paginate(24);
        $items->getCollection()->transform(function ($item) {
            $weight = (string) $item->weight_grams;
            $item->formatted_weight = str_contains($weight, '.')
                ? rtrim(rtrim($weight, '0'), '.')
                : $weight;
            $item->photo = MenuPhoto::pathFor($item->name);

            return $item;
        });

        return view('storefront.catalog', [
            'items' => $items,
            'cartCount' => array_sum(session('customer_cart', [])),
        ]);
    }
}
