<?php

namespace App\Http\Controllers;

use App\Support\AccountAccess;
use App\Support\OrderNumber;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OwnerSessionController extends Controller
{
    public function create(): View|RedirectResponse
    {
        if (AccountAccess::allows(Auth::user(), 'BUSINESS_OWNER')) {
            return redirect()->route('owner.orders');
        }

        return view('owner.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:72'],
        ]);

        $credentials['email'] = strtolower($credentials['email']);
        $credentials['role'] = 'BUSINESS_OWNER';
        $credentials['is_active'] = true;

        if (! Auth::attempt($credentials)) {
            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        if (! AccountAccess::allows(Auth::user(), 'BUSINESS_OWNER')) {
            Auth::logout();

            return back()
                ->withErrors(['email' => 'The sign-in details are incorrect.'])
                ->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->route('owner.orders');
    }

    public function orders(Request $request): View
    {
        $user = $request->user();

        abort_unless(AccountAccess::allows($user, 'BUSINESS_OWNER', 'OUTLET_STAFF'), 403);
        $canManage = $user->role === 'BUSINESS_OWNER';
        $ordersRoute = $canManage ? 'owner.orders' : 'staff.orders';
        $outletOrders = DB::table('customer_orders')
            ->when(! $canManage, fn ($query) => $query->where('fulfilling_outlet_id', $user->outlet_id));

        $statuses = [
            'SUBMITTED' => 'Submitted',
            'SOURCING' => 'Sourcing',
            'CONFIRMED' => 'Confirmed',
            'FULFILLED' => 'Fulfilled',
            'CANCELLED' => 'Cancelled',
        ];
        $status = $request->query('status');
        $status = is_string($status) ? strtoupper($status) : null;
        $status = isset($statuses[$status]) ? $status : null;

        $statusCounts = (clone $outletOrders)
            ->select('status')
            ->selectRaw('COUNT(*) AS order_count')
            ->groupBy('status')
            ->pluck('order_count', 'status');

        $orders = $outletOrders
            ->select('order_id', 'order_reference', 'status', 'submitted_at')
            ->when($status !== null, fn ($query) => $query->where('status', $status))
            ->orderByDesc('submitted_at')
            ->orderByDesc('order_id')
            ->paginate(25);
        if ($status !== null) {
            $orders->appends(['status' => $status]);
        }
        $orders->getCollection()->transform(function ($order) {
            $order->order_number = OrderNumber::fromId($order->order_id);

            return $order;
        });

        return view('owner.orders', compact('orders', 'statuses', 'status', 'statusCounts', 'ordersRoute', 'canManage'));
    }

    public function replenishment(Request $request): View
    {
        $owner = $request->user();

        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        $outlets = DB::table('outlets')
            ->where('is_active', true)
            ->orderBy('outlet_name')
            ->orderBy('outlet_id')
            ->get(['outlet_id', 'outlet_name']);
        $variants = DB::table('product_variants as v')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->where('p.is_active', true)
            ->orderBy('p.name')
            ->orderBy('v.weight_grams')
            ->orderBy('v.variant_id')
            ->get([
                'v.variant_id',
                'v.weight_grams',
                'v.sku',
                'p.name as product_name',
            ]);
        $offersByVariant = collect();

        if ($variants->isNotEmpty()) {
            $offersByVariant = DB::table('supplier_offers as o')
                ->join('suppliers as s', 's.supplier_id', '=', 'o.supplier_id')
                ->whereIn('o.variant_id', $variants->pluck('variant_id'))
                ->where('o.is_active', true)
                ->where('s.is_active', true)
                ->orderBy('o.unit_cost')
                ->orderBy('s.name')
                ->orderBy('o.offer_id')
                ->get([
                    'o.offer_id',
                    'o.variant_id',
                    'o.unit_cost',
                    's.name as supplier_name',
                ])
                ->groupBy('variant_id');
        }

        $variants->each(function ($variant) use ($offersByVariant): void {
            $offers = $offersByVariant->get($variant->variant_id, collect());
            $lowestCost = $offers->isEmpty()
                ? null
                : $this->toMinorUnits((string) $offers->first()->unit_cost);

            $variant->lowest_offers = $lowestCost === null
                ? collect()
                : $offers
                    ->filter(fn ($offer) => $this->toMinorUnits((string) $offer->unit_cost) === $lowestCost)
                    ->map(function ($offer) use ($lowestCost) {
                        $offer->formatted_unit_cost = $this->formatMinorUnits((string) $lowestCost);
                        $offer->displayed_unit_cost = $this->minorUnitsToDecimal((string) $lowestCost);

                        return $offer;
                    })
                    ->values();
        });

        $replenishments = DB::table('purchase_lines as pl')
            ->join('purchases as pu', 'pu.purchase_id', '=', 'pl.purchase_id')
            ->join('supplier_offers as so', 'so.offer_id', '=', 'pl.offer_id')
            ->join('suppliers as s', 's.supplier_id', '=', 'pu.supplier_id')
            ->join('product_variants as v', 'v.variant_id', '=', 'so.variant_id')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->leftJoin('outlets as o', 'o.outlet_id', '=', 'pu.receiving_outlet_id')
            ->leftJoin('stock_batches as b', 'b.purchase_line_id', '=', 'pl.purchase_line_id')
            ->whereNull('pl.order_line_id')
            ->orderByDesc('pu.purchased_at')
            ->orderByDesc('pl.purchase_line_id')
            ->paginate(20, [
                'pl.purchase_line_id',
                'pl.quantity_ordered',
                'pl.agreed_unit_cost',
                'pu.purchased_at',
                'pu.receiving_outlet_id',
                'o.outlet_name',
                'o.is_active as outlet_is_active',
                's.name as supplier_name',
                'p.name as product_name',
                'v.weight_grams',
                'b.batch_id',
                'b.quantity_received',
                'b.expiry_date',
            ]);
        $replenishments->through(function ($purchaseLine) {
            $purchaseLine->formatted_unit_cost = $this->formatMinorUnits(
                (string) $this->toMinorUnits((string) $purchaseLine->agreed_unit_cost),
            );

            return $purchaseLine;
        });

        return view('owner.replenishment', [
            'outlets' => $outlets,
            'variants' => $variants,
            'replenishments' => $replenishments,
        ]);
    }

    public function recordReplenishment(Request $request): RedirectResponse
    {
        $owner = $request->user();

        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        if ($request->exists('purchase_selection')) {
            $selection = $request->validate([
                'purchase_selection' => ['required', 'string', 'regex:/\A[0-9]+:[0-9]+:[0-9]+\.[0-9]{2}\z/'],
            ])['purchase_selection'];
            [$variantId, $offerId, $unitCost] = explode(':', $selection);
            $request->merge([
                'variant_id' => $variantId,
                'offer_id' => $offerId,
                'displayed_unit_cost' => $unitCost,
            ]);
        }

        $data = $request->validate([
            'outlet_id' => ['required', 'integer', 'min:1'],
            'variant_id' => ['required', 'integer', 'min:1'],
            'offer_id' => ['required', 'integer', 'min:1'],
            'displayed_unit_cost' => ['required', 'regex:/\A[0-9]+\.[0-9]{2}\z/'],
            'quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
        ]);

        DB::transaction(function () use ($data, $owner): void {
            $outlet = DB::table('outlets')
                ->where('outlet_id', $data['outlet_id'])
                ->where('is_active', true)
                ->lockForUpdate()
                ->first(['outlet_id']);

            if ($outlet === null) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'Select an active outlet.',
                ]);
            }

            $variant = DB::table('product_variants as v')
                ->join('products as p', 'p.product_id', '=', 'v.product_id')
                ->where('v.variant_id', $data['variant_id'])
                ->where('p.is_active', true)
                ->lockForUpdate()
                ->first(['v.variant_id']);

            if ($variant === null) {
                throw ValidationException::withMessages([
                    'variant_id' => 'Select an active product variant.',
                ]);
            }

            $eligibleOffers = DB::table('supplier_offers as o')
                ->join('suppliers as s', 's.supplier_id', '=', 'o.supplier_id')
                ->where('o.variant_id', $variant->variant_id)
                ->where('o.is_active', true)
                ->where('s.is_active', true)
                ->orderBy('o.unit_cost')
                ->orderBy('s.name')
                ->orderBy('o.offer_id')
                ->lockForUpdate()
                ->get([
                    'o.offer_id',
                    'o.supplier_id',
                    'o.unit_cost',
                ]);
            $lowestOffer = $eligibleOffers->first();
            $selectedOffer = $eligibleOffers->first(
                fn ($offer) => (int) $offer->offer_id === (int) $data['offer_id'],
            );

            if (
                $lowestOffer === null
                || $selectedOffer === null
                || $this->toMinorUnits((string) $selectedOffer->unit_cost)
                    !== $this->toMinorUnits((string) $lowestOffer->unit_cost)
                || $this->toMinorUnits((string) $selectedOffer->unit_cost)
                    !== $this->toMinorUnits($data['displayed_unit_cost'])
            ) {
                throw ValidationException::withMessages([
                    'offer_id' => 'Supplier offers have changed or the selected offer is not the current lowest. Review the current lowest offers before recording a replenishment.',
                ]);
            }

            $purchaseId = DB::table('purchases')->insertGetId([
                'supplier_id' => $selectedOffer->supplier_id,
                'receiving_outlet_id' => $outlet->outlet_id,
                'recorded_by' => $owner->getAuthIdentifier(),
                'purchased_at' => now(),
            ], 'purchase_id');
            DB::table('purchase_lines')->insert([
                'purchase_id' => $purchaseId,
                'offer_id' => $selectedOffer->offer_id,
                'quantity_ordered' => (int) $data['quantity'],
                'agreed_unit_cost' => $selectedOffer->unit_cost,
                'order_line_id' => null,
            ]);
        }, 3);

        return redirect()
            ->route('owner.replenishment')
            ->with('status', 'Outlet replenishment purchase recorded.');
    }

    public function receiveReplenishmentStock(Request $request, int $purchase_line_id): RedirectResponse
    {
        $owner = $request->user();

        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        $data = $request->validate([
            'expiry_date' => ['required', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($data, $owner, $purchase_line_id): void {
            $purchaseLine = DB::table('purchase_lines')
                ->where('purchase_line_id', $purchase_line_id)
                ->whereNull('order_line_id')
                ->lockForUpdate()
                ->first([
                    'purchase_line_id',
                    'purchase_id',
                    'quantity_ordered',
                ]);

            abort_if($purchaseLine === null, 404);

            $this->receivePurchaseLineStock(
                $purchaseLine,
                null,
                $data['expiry_date'],
                (int) $owner->getAuthIdentifier(),
            );
        }, 3);

        return redirect()
            ->route('owner.replenishment')
            ->with('status', 'Replenishment stock received.');
    }

    public function orderDetails(Request $request, string $order_reference): View
    {
        $user = $request->user();

        abort_unless(AccountAccess::allows($user, 'BUSINESS_OWNER', 'OUTLET_STAFF'), 403);
        $canManage = $user->role === 'BUSINESS_OWNER';

        $order = DB::table('customer_orders as co')
            ->leftJoin('outlets as fulfilling_outlet', 'fulfilling_outlet.outlet_id', '=', 'co.fulfilling_outlet_id')
            ->where('co.order_reference', $order_reference)
            ->when(! $canManage, fn ($query) => $query->where('co.fulfilling_outlet_id', $user->outlet_id))
            ->first([
                'co.order_id',
                'co.order_reference',
                'co.status',
                'co.submitted_at',
                'co.customer_name',
                'co.customer_phone',
                'co.fulfilling_outlet_id',
                'fulfilling_outlet.outlet_name as fulfilling_outlet_name',
            ]);

        abort_if($order === null, 404);
        $orderNumber = OrderNumber::fromId($order->order_id);

        $totalMinorUnits = '0';
        $lines = DB::table('customer_order_lines as l')
            ->join('product_variants as v', 'v.variant_id', '=', 'l.variant_id')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->where('l.order_id', $order->order_id)
            ->orderBy('l.order_line_id')
            ->get([
                'p.name as product_name',
                'v.weight_grams',
                'l.variant_id',
                'l.order_line_id',
                'l.quantity_ordered',
                'l.selling_unit_price',
            ])
            ->map(function ($line) use (&$totalMinorUnits) {
                $unitPriceMinorUnits = $this->toMinorUnits((string) $line->selling_unit_price);
                $lineTotalMinorUnits = $this->multiplyMinorUnits(
                    $unitPriceMinorUnits,
                    (int) $line->quantity_ordered,
                );
                $weight = (string) $line->weight_grams;

                $line->formatted_unit_price = $this->formatMinorUnits($unitPriceMinorUnits);
                $line->formatted_line_total = $this->formatMinorUnits($lineTotalMinorUnits);
                $line->formatted_weight = str_contains($weight, '.')
                    ? rtrim(rtrim($weight, '0'), '.')
                    : $weight;
                $totalMinorUnits = $this->addMinorUnits($totalMinorUnits, $lineTotalMinorUnits);

                return $line;
            });

        $reservationsByOrderLine = collect();

        if ($lines->isNotEmpty()) {
            $reservationsByOrderLine = DB::table('stock_reservations')
                ->whereIn('order_line_id', $lines->pluck('order_line_id'))
                ->where('status', 'ACTIVE')
                ->select('order_line_id')
                ->selectRaw('SUM(quantity_reserved) AS reserved_quantity')
                ->groupBy('order_line_id')
                ->get()
                ->keyBy('order_line_id');
        }

        $lines->each(function ($line) use ($reservationsByOrderLine) {
            $reservation = $reservationsByOrderLine->get($line->order_line_id);
            $line->reserved_quantity = $reservation === null ? 0 : (int) $reservation->reserved_quantity;
        });

        if (! $canManage) {
            return view('owner.order-details', [
                'order' => $order,
                'orderNumber' => $orderNumber,
                'lines' => $lines,
                'formatted_order_total' => $this->formatMinorUnits($totalMinorUnits),
                'canManage' => false,
            ]);
        }

        $variantIds = $lines->pluck('variant_id')->unique()->values();
        $offersByVariant = collect();

        if ($variantIds->isNotEmpty()) {
            $offersByVariant = DB::table('supplier_offers as o')
                ->join('suppliers as s', 's.supplier_id', '=', 'o.supplier_id')
                ->whereIn('o.variant_id', $variantIds)
                ->where('o.is_active', true)
                ->where('s.is_active', true)
                ->orderBy('o.variant_id')
                ->orderBy('o.unit_cost')
                ->orderBy('s.name')
                ->orderBy('o.offer_id')
                ->get([
                    'o.offer_id',
                    'o.variant_id',
                    'o.unit_cost',
                    's.name as supplier_name',
                ])
                ->groupBy('variant_id');
        }

        $lines->each(function ($line) use ($offersByVariant) {
            $offers = $offersByVariant->get($line->variant_id, collect());
            $lowestPriceMinorUnits = $offers->isEmpty()
                ? null
                : $this->toMinorUnits((string) $offers->first()->unit_cost);
            $lowestPriceCount = $lowestPriceMinorUnits === null
                ? 0
                : $offers->filter(function ($offer) use ($lowestPriceMinorUnits) {
                    return $this->toMinorUnits((string) $offer->unit_cost) === $lowestPriceMinorUnits;
                })->count();

            $line->offers = $offers->map(function ($offer) use ($lowestPriceMinorUnits, $lowestPriceCount) {
                $offerPriceMinorUnits = $this->toMinorUnits((string) $offer->unit_cost);
                $offer->formatted_unit_cost = $this->formatMinorUnits($offerPriceMinorUnits);
                $offer->displayed_unit_cost = $this->minorUnitsToDecimal($offerPriceMinorUnits);
                $offer->is_lowest_price = $offerPriceMinorUnits === $lowestPriceMinorUnits;
                $offer->lowest_price_is_tied = $offer->is_lowest_price && $lowestPriceCount > 1;

                return $offer;
            });
        });

        $activeOutlets = DB::table('outlets')
            ->where('is_active', true)
            ->orderBy('outlet_name')
            ->get(['outlet_id', 'outlet_name']);
        $purchaseRecords = collect();
        $stockBatchesByPurchaseLine = collect();

        if ($lines->isNotEmpty()) {
            $purchaseRecords = DB::table('purchase_lines as pl')
                ->join('purchases as pu', 'pu.purchase_id', '=', 'pl.purchase_id')
                ->join('suppliers as s', 's.supplier_id', '=', 'pu.supplier_id')
                ->leftJoin('outlets as o', 'o.outlet_id', '=', 'pu.receiving_outlet_id')
                ->whereIn('pl.order_line_id', $lines->pluck('order_line_id'))
                ->orderBy('pl.purchase_line_id')
                ->get([
                    'pl.order_line_id',
                    'pl.purchase_line_id',
                    'pu.receiving_outlet_id',
                    'pl.quantity_ordered',
                    'pl.agreed_unit_cost',
                    's.name as supplier_name',
                    'o.outlet_name as receiving_outlet_name',
                ]);
        }

        if ($purchaseRecords->isNotEmpty()) {
            $stockBatchesByPurchaseLine = DB::table('stock_batches')
                ->whereIn('purchase_line_id', $purchaseRecords->pluck('purchase_line_id')->unique())
                ->orderBy('batch_id')
                ->get([
                    'batch_id',
                    'purchase_line_id',
                    'quantity_received',
                    'expiry_date',
                ])
                ->groupBy('purchase_line_id');
        }

        $purchasesByOrderLine = $purchaseRecords->groupBy('order_line_id');

        $lines->each(function ($line) use ($purchasesByOrderLine, $activeOutlets, $stockBatchesByPurchaseLine) {
            $line->recorded_purchases = $purchasesByOrderLine
                ->get($line->order_line_id, collect())
                ->map(function ($purchase) use ($activeOutlets, $stockBatchesByPurchaseLine) {
                    $purchase->formatted_agreed_unit_cost = $this->formatMinorUnits(
                        $this->toMinorUnits((string) $purchase->agreed_unit_cost),
                    );
                    $purchase->stock_batches = $stockBatchesByPurchaseLine
                        ->get($purchase->purchase_line_id, collect());
                    $purchase->available_outlets = $activeOutlets->filter(function ($outlet) use ($purchase) {
                        return $purchase->receiving_outlet_id === null
                            || (int) $outlet->outlet_id === (int) $purchase->receiving_outlet_id;
                    })->values();

                    return $purchase;
                });
        });

        return view('owner.order-details', [
            'order' => $order,
            'orderNumber' => $orderNumber,
            'canManage' => true,
            'lines' => $lines,
            'activeOutlets' => $activeOutlets,
            'formatted_order_total' => $this->formatMinorUnits($totalMinorUnits),
            'can_record_purchases' => in_array($order->status, ['SUBMITTED', 'SOURCING'], true),
            'can_confirm_order' => in_array($order->status, ['SUBMITTED', 'SOURCING'], true),
            'can_fulfill_order' => $order->status === 'CONFIRMED',
            'can_cancel_order' => in_array($order->status, ['SUBMITTED', 'SOURCING', 'CONFIRMED'], true),
        ]);
    }

    public function confirmOrder(Request $request, string $order_reference): RedirectResponse
    {
        $owner = $request->user();

        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        $data = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
        ]);

        DB::transaction(function () use ($order_reference, $data): void {
            $order = DB::table('customer_orders')
                ->where('order_reference', $order_reference)
                ->lockForUpdate()
                ->first([
                    'order_id',
                    'status',
                    'fulfilling_outlet_id',
                ]);

            abort_if($order === null, 404);

            if (! in_array($order->status, ['SUBMITTED', 'SOURCING'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Only submitted or sourcing orders can be confirmed.',
                ]);
            }

            $lines = DB::table('customer_order_lines')
                ->where('order_id', $order->order_id)
                ->orderBy('order_line_id')
                ->lockForUpdate()
                ->get([
                    'order_line_id',
                    'variant_id',
                    'quantity_ordered',
                ]);

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'stock' => 'An order without lines cannot be confirmed.',
                ]);
            }

            $variantDetails = DB::table('product_variants as v')
                ->join('products as p', 'p.product_id', '=', 'v.product_id')
                ->whereIn('v.variant_id', $lines->pluck('variant_id')->unique())
                ->get([
                    'v.variant_id',
                    'p.name as product_name',
                    'v.weight_grams',
                ])
                ->keyBy('variant_id');
            $lines->each(function ($line) use ($variantDetails): void {
                $variant = $variantDetails->get($line->variant_id);
                $line->product_name = $variant->product_name ?? 'Variant '.$line->variant_id;
                $line->weight_grams = $variant->weight_grams ?? null;
            });

            $selectedOutletId = $order->fulfilling_outlet_id === null
                ? (isset($data['outlet_id']) ? (int) $data['outlet_id'] : null)
                : (int) $order->fulfilling_outlet_id;

            if ($selectedOutletId === null) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'Select an active fulfilling outlet before confirming this order.',
                ]);
            }

            if (
                $order->fulfilling_outlet_id !== null
                && isset($data['outlet_id'])
                && (int) $data['outlet_id'] !== $selectedOutletId
            ) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'This order is already assigned to a different fulfilling outlet.',
                ]);
            }

            $outlet = DB::table('outlets')
                ->where('outlet_id', $selectedOutletId)
                ->lockForUpdate()
                ->first(['outlet_id', 'outlet_name', 'is_active']);

            if ($outlet === null || ! $outlet->is_active) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'Select an active fulfilling outlet.',
                ]);
            }

            $orderLineIds = $lines->pluck('order_line_id')
                ->map(fn ($lineId) => (int) $lineId)
                ->values();
            $variantIds = $lines->pluck('variant_id')->unique()->values();
            $cancelledOrderLineIds = DB::table('customer_order_lines as linked_line')
                ->join('customer_orders as linked_order', 'linked_order.order_id', '=', 'linked_line.order_id')
                ->whereIn('linked_line.variant_id', $variantIds)
                ->where('linked_order.status', 'CANCELLED')
                ->pluck('linked_line.order_line_id')
                ->map(fn ($lineId) => (int) $lineId);
            $eligibleOrderLineIds = $orderLineIds->merge($cancelledOrderLineIds)->unique()->values();
            $batchQuery = DB::table('stock_batches as b')
                ->join('purchase_lines as pl', 'pl.purchase_line_id', '=', 'b.purchase_line_id')
                ->join('supplier_offers as so', 'so.offer_id', '=', 'pl.offer_id')
                ->join('purchases as pu', 'pu.purchase_id', '=', 'pl.purchase_id')
                ->whereIn('so.variant_id', $variantIds)
                ->where('pu.receiving_outlet_id', $selectedOutletId)
                ->where('b.expiry_date', '>=', today()->toDateString())
                ->where(function ($query) use ($eligibleOrderLineIds): void {
                    $query->whereIn('pl.order_line_id', $eligibleOrderLineIds)
                        ->orWhereNull('pl.order_line_id');
                })
                ->orderBy('b.batch_id')
                ->lockForUpdate();

            $batches = $batchQuery->get([
                'b.batch_id',
                'b.expiry_date',
                'b.quantity_remaining',
                'so.variant_id',
                'pu.receiving_outlet_id as outlet_id',
                'pl.order_line_id as purchase_order_line_id',
            ]);

            $batches->each(function ($batch) use ($orderLineIds): void {
                $batch->pool_priority = $orderLineIds->contains((int) $batch->purchase_order_line_id) ? 0 : 1;
            });

            $reservedQuantitiesByBatch = collect();

            if ($batches->isNotEmpty()) {
                $reservedQuantitiesByBatch = DB::table('stock_reservations')
                    ->whereIn('batch_id', $batches->pluck('batch_id'))
                    ->where('status', 'ACTIVE')
                    ->orderBy('reservation_id')
                    ->lockForUpdate()
                    ->get(['batch_id', 'quantity_reserved'])
                    ->groupBy('batch_id')
                    ->map(fn ($reservations) => (int) $reservations->sum('quantity_reserved'));
            }

            $batches->each(function ($batch) use ($reservedQuantitiesByBatch) {
                $reserved = (int) $reservedQuantitiesByBatch->get($batch->batch_id, 0);
                $batch->available_quantity = max(0, (int) $batch->quantity_remaining - $reserved);
            });

            $reservationPlan = $this->planReservationsForOutlet($lines, $batches, $selectedOutletId);

            if ($reservationPlan['shortages'] !== []) {
                $shortages = collect($reservationPlan['shortages'])
                    ->map(function ($shortage) {
                        $weight = $shortage['weight_grams'] === null
                            ? ''
                            : ' ('.rtrim(rtrim((string) $shortage['weight_grams'], '0'), '.').' g)';

                        return $shortage['product_name'].$weight.': short '
                            .$shortage['shortage'].' of '.$shortage['requested'].' units';
                    })
                    ->implode('; ');

                throw ValidationException::withMessages([
                    'stock' => 'Insufficient eligible stock at '.$outlet->outlet_name.': '.$shortages.'.',
                ]);
            }

            foreach ($reservationPlan['allocations'] as $allocation) {
                DB::table('stock_reservations')->insert([
                    'order_line_id' => $allocation['order_line_id'],
                    'batch_id' => $allocation['batch_id'],
                    'quantity_reserved' => $allocation['quantity_reserved'],
                    'status' => 'ACTIVE',
                    'reserved_at' => now(),
                    'closed_at' => null,
                ]);
            }

            DB::table('customer_orders')
                ->where('order_id', $order->order_id)
                ->update([
                    'fulfilling_outlet_id' => $selectedOutletId,
                    'status' => 'CONFIRMED',
                ]);
        }, 3);

        return redirect()
            ->route('owner.orders.show', ['order_reference' => $order_reference])
            ->with('status', 'Order confirmed and stock reserved.');
    }

    public function fulfillOrder(Request $request, string $order_reference): RedirectResponse
    {
        $owner = $request->user();

        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        DB::transaction(function () use ($order_reference, $owner): void {
            $order = DB::table('customer_orders')
                ->where('order_reference', $order_reference)
                ->lockForUpdate()
                ->first([
                    'order_id',
                    'status',
                    'fulfilling_outlet_id',
                ]);

            abort_if($order === null, 404);

            if ($order->status !== 'CONFIRMED') {
                throw ValidationException::withMessages([
                    'fulfillment' => 'Only confirmed orders can be marked as fulfilled.',
                ]);
            }

            if ($order->fulfilling_outlet_id === null) {
                throw ValidationException::withMessages([
                    'fulfillment' => 'The confirmed order has no fulfilling outlet assigned.',
                ]);
            }

            if (DB::table('outlets')->where('outlet_id', $order->fulfilling_outlet_id)
                ->where('is_active', true)->lockForUpdate()->first() === null) {
                throw ValidationException::withMessages(['fulfillment' => 'The fulfilling outlet is inactive.']);
            }

            $lines = DB::table('customer_order_lines')
                ->where('order_id', $order->order_id)
                ->orderBy('order_line_id')
                ->lockForUpdate()
                ->get([
                    'order_line_id',
                    'variant_id',
                    'quantity_ordered',
                ]);

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'fulfillment' => 'The confirmed order has no lines to fulfill.',
                ]);
            }

            $lineIds = $lines->pluck('order_line_id');
            $lineIdsById = $lines->keyBy('order_line_id');
            $candidateReservations = DB::table('stock_reservations')
                ->whereIn('order_line_id', $lineIds)
                ->where('status', 'ACTIVE')
                ->orderBy('reservation_id')
                ->get([
                    'reservation_id',
                    'order_line_id',
                    'batch_id',
                    'quantity_reserved',
                ]);

            if ($candidateReservations->isEmpty()) {
                throw ValidationException::withMessages([
                    'fulfillment' => 'Active reservations no longer cover every order line. No stock was deducted.',
                ]);
            }

            $batchIds = $candidateReservations->pluck('batch_id')->unique()->sort()->values();
            $batches = DB::table('stock_batches as b')
                ->join('purchase_lines as pl', 'pl.purchase_line_id', '=', 'b.purchase_line_id')
                ->join('supplier_offers as so', 'so.offer_id', '=', 'pl.offer_id')
                ->join('purchases as pu', 'pu.purchase_id', '=', 'pl.purchase_id')
                ->whereIn('b.batch_id', $batchIds)
                ->orderBy('b.batch_id')
                ->lockForUpdate()
                ->get([
                    'b.batch_id',
                    'b.quantity_remaining',
                    'b.expiry_date',
                    'so.variant_id',
                    'pu.receiving_outlet_id as outlet_id',
                ])
                ->keyBy('batch_id');

            if ($batches->count() !== $batchIds->count()) {
                throw ValidationException::withMessages([
                    'fulfillment' => 'A reserved stock batch is missing or inconsistent. No stock was deducted.',
                ]);
            }

            $activeReservations = DB::table('stock_reservations')
                ->whereIn('batch_id', $batchIds)
                ->where('status', 'ACTIVE')
                ->orderBy('reservation_id')
                ->lockForUpdate()
                ->get([
                    'reservation_id',
                    'order_line_id',
                    'batch_id',
                    'quantity_reserved',
                ]);
            $orderReservations = $activeReservations
                ->whereIn('order_line_id', $lineIds)
                ->values();
            $reservedByLine = $orderReservations
                ->groupBy('order_line_id')
                ->map(fn ($reservations) => (int) $reservations->sum('quantity_reserved'));

            foreach ($lines as $line) {
                if ((int) $reservedByLine->get($line->order_line_id, 0) !== (int) $line->quantity_ordered) {
                    throw ValidationException::withMessages([
                        'fulfillment' => 'Active reservations do not exactly cover every order line. No stock was deducted.',
                    ]);
                }
            }

            $reservedByBatch = $activeReservations
                ->groupBy('batch_id')
                ->map(fn ($reservations) => (int) $reservations->sum('quantity_reserved'));

            foreach ($reservedByBatch as $batchId => $reservedQuantity) {
                $batch = $batches->get($batchId);

                if ($batch === null || (int) $batch->quantity_remaining < $reservedQuantity) {
                    throw ValidationException::withMessages([
                        'fulfillment' => 'A reserved batch has insufficient remaining stock. No stock was deducted.',
                    ]);
                }
            }

            $today = today()->toDateString();

            foreach ($orderReservations as $reservation) {
                $line = $lineIdsById->get($reservation->order_line_id);
                $batch = $batches->get($reservation->batch_id);

                if (
                    $line === null
                    || $batch === null
                    || (int) $batch->variant_id !== (int) $line->variant_id
                    || (int) $batch->outlet_id !== (int) $order->fulfilling_outlet_id
                    || (string) $batch->expiry_date < $today
                ) {
                    throw ValidationException::withMessages([
                        'fulfillment' => 'A reserved batch is expired or does not match the order and fulfilling outlet. No stock was deducted.',
                    ]);
                }
            }

            $existingMovement = DB::table('stock_movements')
                ->whereIn('reservation_id', $orderReservations->pluck('reservation_id'))
                ->where('movement_type', 'WEBSITE_FULFILLMENT')
                ->exists();

            if ($existingMovement) {
                throw ValidationException::withMessages([
                    'fulfillment' => 'A fulfillment movement already exists for an active reservation. No stock was deducted.',
                ]);
            }

            $closedAt = now();

            foreach ($orderReservations as $reservation) {
                $quantity = (int) $reservation->quantity_reserved;
                $batchUpdated = DB::table('stock_batches')
                    ->where('batch_id', $reservation->batch_id)
                    ->where('quantity_remaining', '>=', $quantity)
                    ->decrement('quantity_remaining', $quantity);

                if ($batchUpdated !== 1) {
                    throw ValidationException::withMessages([
                        'fulfillment' => 'A reserved batch no longer has sufficient stock. No stock was deducted.',
                    ]);
                }

                DB::table('stock_movements')->insert([
                    'batch_id' => $reservation->batch_id,
                    'movement_type' => 'WEBSITE_FULFILLMENT',
                    'quantity_change' => -$quantity,
                    'occurred_at' => $closedAt,
                    'performed_by' => $owner->getAuthIdentifier(),
                    'sale_line_id' => null,
                    'reason' => 'Website order '.$order_reference.' fulfilled',
                    'reservation_id' => $reservation->reservation_id,
                ]);

                DB::table('stock_reservations')
                    ->where('reservation_id', $reservation->reservation_id)
                    ->update([
                        'status' => 'FULFILLED',
                        'closed_at' => $closedAt,
                    ]);
            }

            DB::table('customer_orders')
                ->where('order_id', $order->order_id)
                ->update(['status' => 'FULFILLED']);
        }, 3);

        return redirect()
            ->route('owner.orders.show', ['order_reference' => $order_reference])
            ->with('status', 'Order marked as fulfilled.');
    }

    public function cancelOrder(Request $request, string $order_reference): RedirectResponse
    {
        $owner = $request->user();

        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        $cancelled = DB::transaction(function () use ($order_reference): bool {
            $order = DB::table('customer_orders')
                ->where('order_reference', $order_reference)
                ->lockForUpdate()
                ->first([
                    'order_id',
                    'status',
                ]);

            abort_if($order === null, 404);

            if ($order->status === 'CANCELLED') {
                return false;
            }

            if ($order->status === 'FULFILLED') {
                throw ValidationException::withMessages([
                    'order' => 'A fulfilled order cannot be cancelled.',
                ]);
            }

            if (! in_array($order->status, ['SUBMITTED', 'SOURCING', 'CONFIRMED'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Only submitted, sourcing, or confirmed orders can be cancelled.',
                ]);
            }

            $lines = DB::table('customer_order_lines')
                ->where('order_id', $order->order_id)
                ->orderBy('order_line_id')
                ->lockForUpdate()
                ->get(['order_line_id']);
            $lineIds = $lines->pluck('order_line_id');

            if ($lineIds->isNotEmpty()) {
                $candidateReservations = DB::table('stock_reservations')
                    ->whereIn('order_line_id', $lineIds)
                    ->where('status', 'ACTIVE')
                    ->orderBy('reservation_id')
                    ->get(['reservation_id', 'batch_id']);

                if ($candidateReservations->isNotEmpty()) {
                    $batchIds = $candidateReservations->pluck('batch_id')->unique()->sort()->values();
                    $batches = DB::table('stock_batches')
                        ->whereIn('batch_id', $batchIds)
                        ->orderBy('batch_id')
                        ->lockForUpdate()
                        ->get(['batch_id']);

                    if ($batches->count() !== $batchIds->count()) {
                        throw ValidationException::withMessages([
                            'order' => 'An active reservation references a missing stock batch. The order was not cancelled.',
                        ]);
                    }

                    $activeReservations = DB::table('stock_reservations')
                        ->whereIn('batch_id', $batchIds)
                        ->where('status', 'ACTIVE')
                        ->orderBy('reservation_id')
                        ->lockForUpdate()
                        ->get(['reservation_id', 'order_line_id']);
                    $orderReservations = $activeReservations
                        ->whereIn('order_line_id', $lineIds)
                        ->values();
                    $closedAt = now();

                    foreach ($orderReservations as $reservation) {
                        $updated = DB::table('stock_reservations')
                            ->where('reservation_id', $reservation->reservation_id)
                            ->where('status', 'ACTIVE')
                            ->update([
                                'status' => 'RELEASED',
                                'closed_at' => $closedAt,
                            ]);

                        if ($updated !== 1) {
                            throw ValidationException::withMessages([
                                'order' => 'An active reservation changed while the order was being cancelled. No changes were saved.',
                            ]);
                        }
                    }
                }
            }

            DB::table('customer_orders')
                ->where('order_id', $order->order_id)
                ->update(['status' => 'CANCELLED']);

            return true;
        }, 3);

        return redirect()
            ->route('owner.orders.show', ['order_reference' => $order_reference])
            ->with('status', $cancelled
                ? 'Order cancelled and active reservations released.'
                : 'Order was already cancelled.');
    }

    public function receivePurchaseStock(Request $request, string $order_reference, int $purchase_line_id): RedirectResponse
    {
        $owner = $request->user();

        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        $data = $request->validate([
            'outlet_id' => ['required', 'integer', 'min:1'],
            'expiry_date' => ['required', 'date_format:Y-m-d'],
        ]);

        DB::transaction(function () use ($data, $order_reference, $purchase_line_id, $owner): void {
            $purchaseLine = DB::table('purchase_lines as pl')
                ->join('customer_order_lines as ol', 'ol.order_line_id', '=', 'pl.order_line_id')
                ->join('customer_orders as o', 'o.order_id', '=', 'ol.order_id')
                ->where('o.order_reference', $order_reference)
                ->where('pl.purchase_line_id', $purchase_line_id)
                ->lockForUpdate()
                ->first([
                    'pl.purchase_line_id',
                    'pl.purchase_id',
                    'pl.quantity_ordered',
                ]);

            abort_if($purchaseLine === null, 404);

            $this->receivePurchaseLineStock(
                $purchaseLine,
                (int) $data['outlet_id'],
                $data['expiry_date'],
                (int) $owner->getAuthIdentifier(),
            );
        });

        return redirect()
            ->route('owner.orders.show', ['order_reference' => $order_reference])
            ->with('status', 'Supplier stock received.');
    }

    private function receivePurchaseLineStock(
        object $purchaseLine,
        ?int $requestedOutletId,
        string $expiryDate,
        int $ownerId,
    ): void {
        $purchase = DB::table('purchases')
            ->where('purchase_id', $purchaseLine->purchase_id)
            ->lockForUpdate()
            ->first(['purchase_id', 'receiving_outlet_id']);

        abort_if($purchase === null, 404);

        $outletId = $requestedOutletId
            ?? ($purchase->receiving_outlet_id === null ? null : (int) $purchase->receiving_outlet_id);

        if ($outletId === null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'This purchase must be assigned to an outlet before receiving stock.',
            ]);
        }

        $outlet = DB::table('outlets')
            ->where('outlet_id', $outletId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first(['outlet_id']);

        if ($outlet === null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Select an active receiving outlet.',
            ]);
        }

        if (
            $purchase->receiving_outlet_id !== null
            && (int) $purchase->receiving_outlet_id !== (int) $outlet->outlet_id
        ) {
            throw ValidationException::withMessages([
                'outlet_id' => 'This purchase is assigned to a different receiving outlet.',
            ]);
        }

        $existingBatch = DB::table('stock_batches')
            ->where('purchase_line_id', $purchaseLine->purchase_line_id)
            ->lockForUpdate()
            ->first(['batch_id']);

        if ($existingBatch !== null) {
            throw ValidationException::withMessages([
                'receipt' => 'Stock has already been received for this purchase line.',
            ]);
        }

        if ($purchase->receiving_outlet_id === null) {
            DB::table('purchases')
                ->where('purchase_id', $purchase->purchase_id)
                ->update(['receiving_outlet_id' => $outlet->outlet_id]);
        }

        $quantity = (int) $purchaseLine->quantity_ordered;
        $batchId = DB::table('stock_batches')->insertGetId([
            'purchase_line_id' => $purchaseLine->purchase_line_id,
            'quantity_received' => $quantity,
            'quantity_remaining' => $quantity,
            'expiry_date' => $expiryDate,
            'received_at' => now(),
        ], 'batch_id');

        DB::table('stock_movements')->insert([
            'batch_id' => $batchId,
            'movement_type' => 'RECEIPT',
            'quantity_change' => $quantity,
            'occurred_at' => now(),
            'performed_by' => $ownerId,
            'sale_line_id' => null,
            'reservation_id' => null,
        ]);
    }

    public function recordPurchase(Request $request, string $order_reference, int $order_line_id): RedirectResponse
    {
        $owner = $request->user();

        abort_unless($owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);

        $data = $request->validate([
            'offer_id' => ['required', 'integer', 'min:1'],
            'displayed_unit_cost' => ['required', 'regex:/\A[0-9]+\.[0-9]{2}\z/'],
        ]);

        DB::transaction(function () use ($data, $order_reference, $order_line_id, $owner): void {
            $order = DB::table('customer_orders')
                ->where('order_reference', $order_reference)
                ->lockForUpdate()
                ->first(['order_id', 'status']);

            abort_if($order === null, 404);

            $line = DB::table('customer_order_lines')
                ->where('order_id', $order->order_id)
                ->where('order_line_id', $order_line_id)
                ->lockForUpdate()
                ->first(['order_line_id', 'variant_id', 'quantity_ordered']);

            abort_if($line === null, 404);

            if (! in_array($order->status, ['SUBMITTED', 'SOURCING'], true)) {
                throw ValidationException::withMessages([
                    'order' => 'Purchases can only be recorded while the order is submitted or sourcing.',
                ]);
            }

            $existingPurchase = DB::table('purchase_lines')
                ->where('order_line_id', $line->order_line_id)
                ->lockForUpdate()
                ->first(['purchase_line_id']);

            if ($existingPurchase !== null) {
                throw ValidationException::withMessages([
                    'purchase' => 'A purchase has already been recorded for this order line.',
                ]);
            }

            $eligibleOffers = DB::table('supplier_offers as o')
                ->join('suppliers as s', 's.supplier_id', '=', 'o.supplier_id')
                ->where('o.variant_id', $line->variant_id)
                ->where('o.is_active', true)
                ->where('s.is_active', true)
                ->orderBy('o.unit_cost')
                ->orderBy('s.name')
                ->orderBy('o.offer_id')
                ->lockForUpdate()
                ->get([
                    'o.offer_id',
                    'o.supplier_id',
                    'o.unit_cost',
                ]);

            $selectedOffer = $eligibleOffers->first(
                fn ($offer) => (int) $offer->offer_id === (int) $data['offer_id'],
            );

            if ($selectedOffer === null) {
                throw ValidationException::withMessages([
                    'offer_id' => 'Supplier offers have changed. Review the current offers before recording a purchase.',
                ]);
            }

            $selectedPriceMinorUnits = $this->toMinorUnits((string) $selectedOffer->unit_cost);
            $lowestPriceMinorUnits = $this->toMinorUnits((string) $eligibleOffers->first()->unit_cost);
            $displayedPriceMinorUnits = $this->toMinorUnits($data['displayed_unit_cost']);

            if (
                $selectedPriceMinorUnits !== $lowestPriceMinorUnits
                || $selectedPriceMinorUnits !== $displayedPriceMinorUnits
            ) {
                throw ValidationException::withMessages([
                    'offer_id' => 'Supplier prices have changed. Review the current lowest offers before recording a purchase.',
                ]);
            }

            $purchaseId = DB::table('purchases')->insertGetId([
                'supplier_id' => $selectedOffer->supplier_id,
                'receiving_outlet_id' => null,
                'recorded_by' => $owner->getAuthIdentifier(),
                'purchased_at' => now(),
            ], 'purchase_id');

            DB::table('purchase_lines')->insert([
                'purchase_id' => $purchaseId,
                'offer_id' => $selectedOffer->offer_id,
                'quantity_ordered' => $line->quantity_ordered,
                'agreed_unit_cost' => $selectedOffer->unit_cost,
                'order_line_id' => $line->order_line_id,
            ]);
        });

        return redirect()
            ->route('owner.orders.show', ['order_reference' => $order_reference])
            ->with('status', 'Supplier purchase recorded.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        abort_unless($request->user()?->role === 'BUSINESS_OWNER', 403);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $redirectRoute = $request->input('redirect_to') === 'customer.login' ? 'customer.login' : 'login';

        return redirect()->route($redirectRoute);
    }

    private function toMinorUnits(string $amount): string
    {
        if (! preg_match('/\A([0-9]+)(?:\.([0-9]{1,2}))?\z/', $amount, $matches)) {
            throw new \UnexpectedValueException('Stored order price is not a valid decimal amount.');
        }

        $whole = ltrim($matches[1], '0');
        $fraction = str_pad($matches[2] ?? '', 2, '0');
        $minorUnits = ltrim(($whole === '' ? '0' : $whole).$fraction, '0');

        return $minorUnits === '' ? '0' : $minorUnits;
    }

    private function multiplyMinorUnits(string $minorUnits, int $quantity): string
    {
        $carry = 0;
        $product = '';

        for ($index = strlen($minorUnits) - 1; $index >= 0; $index--) {
            $digitProduct = ((int) $minorUnits[$index] * $quantity) + $carry;
            $product = (string) ($digitProduct % 10).$product;
            $carry = intdiv($digitProduct, 10);
        }

        while ($carry > 0) {
            $product = (string) ($carry % 10).$product;
            $carry = intdiv($carry, 10);
        }

        $product = ltrim($product, '0');

        return $product === '' ? '0' : $product;
    }

    private function addMinorUnits(string $left, string $right): string
    {
        $leftIndex = strlen($left) - 1;
        $rightIndex = strlen($right) - 1;
        $carry = 0;
        $sum = '';

        while ($leftIndex >= 0 || $rightIndex >= 0 || $carry > 0) {
            $digitSum = $carry;

            if ($leftIndex >= 0) {
                $digitSum += (int) $left[$leftIndex--];
            }

            if ($rightIndex >= 0) {
                $digitSum += (int) $right[$rightIndex--];
            }

            $sum = (string) ($digitSum % 10).$sum;
            $carry = intdiv($digitSum, 10);
        }

        $sum = ltrim($sum, '0');

        return $sum === '' ? '0' : $sum;
    }

    private function formatMinorUnits(string $minorUnits): string
    {
        $minorUnits = str_pad($minorUnits, 3, '0', STR_PAD_LEFT);
        $whole = substr($minorUnits, 0, -2);
        $fraction = substr($minorUnits, -2);
        $whole = preg_replace('/\B(?=(\d{3})+(?!\d))/', ',', $whole);

        return $whole.'.'.$fraction;
    }

    private function minorUnitsToDecimal(string $minorUnits): string
    {
        $minorUnits = str_pad($minorUnits, 3, '0', STR_PAD_LEFT);

        return substr($minorUnits, 0, -2).'.'.substr($minorUnits, -2);
    }

    private function planReservationsForOutlet(Collection $orderLines, Collection $batches, int $outletId): array
    {
        $outletBatches = $batches
            ->filter(fn ($batch) => (int) $batch->outlet_id === $outletId)
            ->sort(function ($left, $right) {
                $poolOrder = (int) $left->pool_priority <=> (int) $right->pool_priority;

                if ($poolOrder !== 0) {
                    return $poolOrder;
                }

                $expiryOrder = strcmp((string) $left->expiry_date, (string) $right->expiry_date);

                return $expiryOrder !== 0
                    ? $expiryOrder
                    : ((int) $left->batch_id <=> (int) $right->batch_id);
            })
            ->values();

        $remainingByBatch = [];

        foreach ($outletBatches as $batch) {
            $remainingByBatch[(int) $batch->batch_id] = (int) $batch->available_quantity;
        }

        $allocations = [];
        $shortages = [];

        foreach ($orderLines as $line) {
            $quantityNeeded = (int) $line->quantity_ordered;
            $requested = $quantityNeeded;

            foreach ($outletBatches as $batch) {
                if ((int) $batch->variant_id !== (int) $line->variant_id) {
                    continue;
                }

                $batchId = (int) $batch->batch_id;
                $available = $remainingByBatch[$batchId];
                $quantityToReserve = min($quantityNeeded, $available);

                if ($quantityToReserve === 0) {
                    continue;
                }

                $allocations[] = [
                    'order_line_id' => $line->order_line_id,
                    'batch_id' => $batchId,
                    'quantity_reserved' => $quantityToReserve,
                ];
                $remainingByBatch[$batchId] -= $quantityToReserve;
                $quantityNeeded -= $quantityToReserve;

                if ($quantityNeeded === 0) {
                    break;
                }
            }

            if ($quantityNeeded > 0) {
                $shortages[] = [
                    'product_name' => $line->product_name,
                    'weight_grams' => $line->weight_grams,
                    'requested' => $requested,
                    'shortage' => $quantityNeeded,
                ];
            }
        }

        return [
            'allocations' => $allocations,
            'shortages' => $shortages,
        ];
    }
}
