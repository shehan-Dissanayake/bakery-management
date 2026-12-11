<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AccountAccess;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OwnerCatalogController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless(AccountAccess::allows($user, 'BUSINESS_OWNER', 'OUTLET_STAFF'), 403);
        $canManage = $user->role === 'BUSINESS_OWNER';

        $currentPrices = DB::table('retail_prices')
            ->select('variant_id')
            ->selectRaw('MAX(effective_from) AS effective_from')
            ->where('effective_from', '<=', $this->currentTimestamp())
            ->groupBy('variant_id');

        $variants = DB::table('products as p')
            ->join('product_variants as v', 'v.product_id', '=', 'p.product_id')
            ->leftJoinSub($currentPrices, 'current_prices', function ($join) {
                $join->on('current_prices.variant_id', '=', 'v.variant_id');
            })
            ->leftJoin('retail_prices as rp', function ($join) {
                $join->on('rp.variant_id', '=', 'current_prices.variant_id')
                    ->on('rp.effective_from', '=', 'current_prices.effective_from');
            })
            ->where('p.is_active', true)
            ->select([
                'p.product_id',
                'p.name as product_name',
                'v.variant_id',
                'v.weight_grams',
                'v.sku',
                'rp.unit_price',
                'rp.effective_from',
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
                $variant->formatted_unit_price = $variant->unit_price === null
                    ? null
                    : number_format((float) $variant->unit_price, 2, '.', '');

                return $variant;
            });

        if (! $canManage) {
            return view('owner.catalog', compact('variants', 'canManage'));
        }

        $menuVisibilityAvailable = Schema::hasColumn('products', 'is_on_menu');
        $products = DB::table('products')
            ->orderBy('name')
            ->orderBy('product_id')
            ->get(['product_id', 'name', 'is_active', $menuVisibilityAvailable ? 'is_on_menu' : DB::raw('1 as is_on_menu')]);

        return view('owner.catalog', [
            'canManage' => true,
            'products' => $products->where('is_active', true),
            'managedProducts' => $products,
            'menuVisibilityAvailable' => $menuVisibilityAvailable,
            'variants' => $variants,
        ]);
    }

    public function updateMenuVisibility(Request $request, int $product): RedirectResponse
    {
        $this->activeOwner($request);
        if (! Schema::hasColumn('products', 'is_on_menu')) {
            return redirect()->route('owner.catalog')->withErrors([
                'product' => 'Apply the menu visibility database migration to enable this action.',
            ]);
        }

        $data = $request->validate(['is_on_menu' => ['required', 'boolean']]);
        $onMenu = (bool) $data['is_on_menu'];

        DB::transaction(function () use ($product, $onMenu): void {
            $row = DB::table('products')->where('product_id', $product)->lockForUpdate()->first();
            abort_if($row === null, 404);
            abort_if($onMenu && ! $row->is_active, 422, 'This product is inactive.');

            DB::table('product_variants')->where('product_id', $product)
                ->orderBy('variant_id')->lockForUpdate()->get(['variant_id']);

            DB::table('products')->where('product_id', $product)->update(['is_on_menu' => $onMenu]);
        }, 3);

        return redirect()->route('owner.catalog')->with('status', $onMenu
            ? 'Product shown on the customer menu when it has a current selling price.'
            : 'Product hidden from the customer menu.');
    }

    public function destroyProduct(Request $request, int $product): RedirectResponse
    {
        $this->activeOwner($request);

        try {
            DB::transaction(function () use ($product): void {
                $row = DB::table('products')->where('product_id', $product)->lockForUpdate()->first(['product_id']);
                abort_if($row === null, 404);

                $variantIds = DB::table('product_variants')->where('product_id', $product)
                    ->orderBy('variant_id')->lockForUpdate()->pluck('variant_id');

                if (DB::table('retail_prices')->whereIn('variant_id', $variantIds)->exists()) {
                    throw ValidationException::withMessages(['product' => 'This product has selling price history. Hide it from the menu to retain that history.']);
                }
                DB::table('product_variants')->whereIn('variant_id', $variantIds)->delete();
                DB::table('products')->where('product_id', $product)->delete();
            }, 3);
        } catch (ValidationException $exception) {
            return redirect()->route('owner.catalog')->withErrors($exception->errors());
        } catch (QueryException $exception) {
            $code = (int) ($exception->errorInfo[1] ?? 0);
            $foreignKeyFailure = $code === 1451
                || ($code === 19 && str_contains($exception->errorInfo[2] ?? '', 'FOREIGN KEY constraint failed'));

            if (! $foreignKeyFailure) {
                throw $exception;
            }

            return redirect()->route('owner.catalog')->withErrors([
                'product' => 'This product is linked to other records. Hide it from the menu to keep its history.',
            ]);
        }

        return redirect()->route('owner.catalog')->with('status', 'Product deleted.');
    }

    public function storeProduct(Request $request): RedirectResponse
    {
        $this->activeOwner($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        DB::table('products')->insert([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'is_active' => true,
        ]);

        return redirect()
            ->route('owner.catalog')
            ->with('status', 'Product created. Add a variant and selling price to publish it.');
    }

    public function storeVariant(Request $request): RedirectResponse
    {
        $owner = $this->activeOwner($request);
        $data = $request->validate([
            'product_id' => ['required', 'integer', 'min:1', Rule::exists('products', 'product_id')->where('is_active', true)],
            'weight_grams' => ['required', 'numeric', 'regex:/\A[0-9]{1,7}(?:\.[0-9]{1,3})?\z/', 'gt:0'],
            'sku' => ['required', 'string', 'max:64', Rule::unique('product_variants', 'sku')],
            'unit_price' => $this->unitPriceRules(),
        ], [
            'weight_grams.unique' => 'This product already has a variant with that weight.',
            'sku.unique' => 'That SKU is already in use.',
        ]);

        $productId = (int) $data['product_id'];
        $weight = $this->normalizeWeight((string) $data['weight_grams']);

        if (DB::table('product_variants')->where('product_id', $productId)->where('weight_grams', $weight)->exists()) {
            throw ValidationException::withMessages([
                'weight_grams' => 'This product already has a variant with that weight.',
            ]);
        }

        try {
            DB::transaction(function () use ($owner, $productId, $weight, $data): void {
                $product = DB::table('products')
                    ->where('product_id', $productId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first(['product_id']);

                if ($product === null) {
                    throw ValidationException::withMessages([
                        'product_id' => 'Select an active product.',
                    ]);
                }

                if (DB::table('product_variants')
                    ->where('product_id', $productId)
                    ->where('weight_grams', $weight)
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'weight_grams' => 'This product already has a variant with that weight.',
                    ]);
                }

                $variantId = DB::table('product_variants')->insertGetId([
                    'product_id' => $productId,
                    'weight_grams' => $weight,
                    'sku' => $data['sku'],
                ], 'variant_id');

                $this->insertRetailPrice($variantId, (string) $data['unit_price'], (int) $owner->user_id);
            });
        } catch (UniqueConstraintViolationException $exception) {
            $this->throwVariantConflict($exception);
        }

        return redirect()
            ->route('owner.catalog')
            ->with('status', 'Variant and selling price added.');
    }

    public function storePrice(Request $request, string $variant_id): RedirectResponse
    {
        $owner = $this->activeOwner($request);
        $data = $request->validate([
            'unit_price' => $this->unitPriceRules(),
        ]);
        $variantId = filter_var($variant_id, FILTER_VALIDATE_INT);

        if ($variantId === false || $variantId < 1) {
            abort(404);
        }

        DB::transaction(function () use ($owner, $variantId, $data): void {
            $variant = DB::table('product_variants as v')
                ->join('products as p', 'p.product_id', '=', 'v.product_id')
                ->where('v.variant_id', $variantId)
                ->where('p.is_active', true)
                ->lockForUpdate()
                ->first(['v.variant_id']);

            abort_if($variant === null, 404);

            $this->insertRetailPrice($variantId, (string) $data['unit_price'], (int) $owner->user_id);
        });

        return redirect()
            ->route('owner.catalog')
            ->with('status', 'New selling price saved. Previous price records and order prices were preserved.');
    }

    private function activeOwner(Request $request): User
    {
        $user = $request->user();

        abort_unless(AccountAccess::allows($user, 'BUSINESS_OWNER'), 403);

        return $user;
    }

    private function insertRetailPrice(int $variantId, string $unitPrice, int $ownerId): void
    {
        $latestPrice = DB::table('retail_prices')
            ->where('variant_id', $variantId)
            ->orderByDesc('effective_from')->lockForUpdate()->first(['effective_from', 'unit_price']);
        $unitPrice = $this->normalizeUnitPrice($unitPrice);
        if ($latestPrice && $this->normalizeUnitPrice((string) $latestPrice->unit_price) === $unitPrice) {
            return;
        }

        $effectiveFrom = now();

        if ($latestPrice !== null) {
            $latestEffectiveFrom = Carbon::parse($latestPrice->effective_from);

            if ($latestEffectiveFrom->greaterThanOrEqualTo($effectiveFrom)) {
                $effectiveFrom = $latestEffectiveFrom->addMicrosecond();
            }
        }

        DB::table('retail_prices')->insert([
            'variant_id' => $variantId,
            'unit_price' => $unitPrice,
            'effective_from' => $effectiveFrom->format('Y-m-d H:i:s.u'),
            'set_by' => $ownerId,
            'recorded_at' => $this->currentTimestamp(),
        ]);
    }

    private function unitPriceRules(): array
    {
        return [
            'required',
            'numeric',
            'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/',
            'gt:0',
        ];
    }

    private function currentTimestamp(): string
    {
        return now()->format('Y-m-d H:i:s.u');
    }

    private function normalizeWeight(string $weight): string
    {
        [$whole, $fraction] = array_pad(explode('.', $weight, 2), 2, '');
        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 3, '0');
    }

    private function normalizeUnitPrice(string $unitPrice): string
    {
        [$whole, $fraction] = array_pad(explode('.', $unitPrice, 2), 2, '');
        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 2, '0');
    }

    private function throwVariantConflict(UniqueConstraintViolationException $exception): never
    {
        $message = strtolower($exception->getMessage());

        if (str_contains($message, 'sku')) {
            throw ValidationException::withMessages([
                'sku' => 'That SKU is already in use.',
            ]);
        }

        if (str_contains($message, 'weight_grams') || str_contains($message, 'uq_product_weight')) {
            throw ValidationException::withMessages([
                'weight_grams' => 'This product already has a variant with that weight.',
            ]);
        }

        throw $exception;
    }
}
