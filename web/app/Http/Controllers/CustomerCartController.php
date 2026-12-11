<?php

namespace App\Http\Controllers;

use App\Queries\CurrentCatalogVariants;
use App\Services\CheckoutPackaging;
use App\Services\CheckoutFulfilment;
use App\Support\AccountAccess;
use App\Support\OnlineOrderType;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CustomerCartController extends Controller
{
    private const CART_KEY = 'customer_cart';

    private const REVIEW_KEY = 'customer_cart_review';

    private const SUBMISSION_KEY = 'customer_cart_submission_key';

    private const CART_ID_KEY = 'customer_cart_id';

    public function add(Request $request): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'variant_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $variantId = (int) $data['variant_id'];

        if (! CurrentCatalogVariants::menu()->where('v.variant_id', $variantId)->exists()) {
            throw ValidationException::withMessages([
                'variant_id' => 'This item is no longer available to add.',
            ]);
        }

        $cart = $this->cartContents();
        $quantity = ($cart[$variantId] ?? 0) + (int) $data['quantity'];

        if ($quantity > 100) {
            throw ValidationException::withMessages([
                'quantity' => 'The cart quantity for each item cannot exceed 100.',
            ]);
        }

        $cart[$variantId] = $quantity;
        $this->saveCart($cart);
        $this->invalidateReview();

        if ($request->expectsJson()) {
            return response()->json([
                'cart_count' => array_sum($cart),
                'message' => 'Item added to your cart.',
            ]);
        }

        return redirect()
            ->route('catalog.index')
            ->with('status', 'Item added to your cart.');
    }

    public function show(): View
    {
        return view('storefront.cart', $this->cartViewData());
    }

    public function showCheckout(Request $request, CheckoutPackaging $packaging, CheckoutFulfilment $fulfilment): View|RedirectResponse
    {
        $profile = $this->authenticatedCustomerProfile($request);

        $cart = $this->cartViewData();
        $choices = $profile && $cart['allAvailable'] ? $packaging->options(array_column($cart['lines'], 'variant_id')) : [];
        $methods = $choices ? $fulfilment->methods(array_keys($choices)) : collect();
        $selected = [];
        foreach ($choices as $variant => $options) {
            $previous = old('packaging.'.$variant);
            $id = is_string($previous) ? (int) strstr($previous, '.', true) : 0;
            $selected[$variant] = $options[$id] ?? $options[0];
        }
        $units = array_column($cart['lines'], 'quantity', 'variant_id');
        $packagingTotal = array_sum(array_map(
            fn ($variant) => $packaging->snapshot($selected[$variant], $units[$variant])['packaging_charge_minor'],
            array_keys($selected),
        ));

        return view('storefront.checkout', [
            ...$cart,
            'customerProfile' => $profile,
            'packagingOptions' => $choices,
            'selectedPackaging' => $selected,
            'packagingTotalMinor' => $packagingTotal,
            'productSubtotalMinor' => $this->cartTotalCents($cart['lines']),
            'fulfilmentOutlets' => $choices ? $fulfilment->outlets() : collect(),
            'deliveryMethods' => $methods,
            'requestedDateMinimum' => $fulfilment->today(),
            'displayDeliveryCharge' => old('fulfilment_method') === 'DELIVERY'
                ? ($methods->firstWhere('id', old('delivery_method_id'))?->price_minor ?? 0) : 0,
        ]);
    }

    public function confirmation(): View|RedirectResponse
    {
        $reference = session('order_reference');

        if (! is_string($reference) || $reference === '') {
            return redirect()->route('catalog.index');
        }

        $profile = $this->authenticatedCustomerProfile(request());
        $order = $profile ? DB::table('customer_orders as o')
            ->leftJoin('outlets as outlet', 'outlet.outlet_id', '=', 'o.fulfilling_outlet_id')
            ->where('o.customer_profile_id', $profile->customer_profile_id)->where('o.order_reference', $reference)
            ->first(['o.*', 'outlet.outlet_name as fulfilling_outlet_name']) : null;

        return view('storefront.confirmation', [
            'orderNumber' => $order ? \App\Support\OrderNumber::fromId($order->order_id) : null,
            'orderStatus' => $order->status ?? session('order_status', 'SUBMITTED'),
            'cartCount' => array_sum(session(self::CART_KEY, [])),
            'order' => $order,
            'orderLines' => $order ? DB::table('customer_order_lines as l')
                ->join('product_variants as v', 'v.variant_id', '=', 'l.variant_id')->join('products as p', 'p.product_id', '=', 'v.product_id')
                ->where('l.order_id', $order->order_id)->orderBy('l.order_line_id')
                ->get(['l.*', 'p.name as product_name', 'v.weight_grams']) : collect(),
        ]);
    }

    private function cartViewData(): array
    {
        $cart = $this->cartContents();
        $lines = $this->cartDetails($cart);
        $allAvailable = $lines !== [] && collect($lines)->every(fn ($line) => $line['available']);
        $reviewToken = null;
        $submissionKey = null;
        $cartId = null;

        if ($lines === []) {
            session()->forget(self::REVIEW_KEY);
        } else {
            $snapshot = $this->snapshot($lines);
            $reviewToken = $this->reviewToken($snapshot);
            session()->put(self::REVIEW_KEY, [
                'lines' => $snapshot,
                'token' => $reviewToken,
            ]);
            $submissionKey = session(self::SUBMISSION_KEY) ?? (string) Str::uuid();
            $cartId = session(self::CART_ID_KEY) ?? (string) Str::uuid();
            session()->put(self::SUBMISSION_KEY, $submissionKey);
            session()->put(self::CART_ID_KEY, $cartId);
        }

        return [
            'lines' => $lines,
            'cartTotal' => $this->formatCents($this->cartTotalCents($lines)),
            'allAvailable' => $allAvailable,
            'reviewToken' => $reviewToken,
            'submissionKey' => $submissionKey,
            'cartId' => $cartId,
            'cartCount' => array_sum($cart),
        ];
    }

    public function update(Request $request, string $variant_id): RedirectResponse
    {
        $variantId = $this->routeVariantId($variant_id);
        $cart = $this->cartContents();

        abort_unless(array_key_exists($variantId, $cart), 404);

        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $cart[$variantId] = (int) $data['quantity'];
        $this->saveCart($cart);
        $this->invalidateReview();

        return redirect()
            ->route('catalog.cart')
            ->with('status', 'Cart quantity updated.');
    }

    public function remove(string $variant_id): RedirectResponse
    {
        $variantId = $this->routeVariantId($variant_id);
        $cart = $this->cartContents();

        abort_unless(array_key_exists($variantId, $cart), 404);

        unset($cart[$variantId]);
        $this->saveCart($cart);
        $this->invalidateReview();

        return redirect()
            ->route('catalog.cart')
            ->with('status', 'Item removed from your cart.');
    }

    public function checkout(Request $request, CheckoutPackaging $packaging, CheckoutFulfilment $fulfilment): RedirectResponse
    {
        $profile = $this->authenticatedCustomerProfile($request);

        if ($profile === null) {
            $request->session()->put('url.intended', route('catalog.checkout'));

            return redirect()->route('customer.login');
        }

        $choice = $request->input('delivery_choice');
        [$method, $quote] = is_string($choice) ? array_pad(explode('.', $choice, 2), 2, null) : [null, null];
        $request->merge(['delivery_method_id' => $method, 'delivery_quote' => $quote]);
        $data = $request->validate([
            'submission_key' => ['required', 'uuid'],
            'cart_id' => ['required', 'uuid'],
            'review_token' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/'],
            'checkout_lines' => ['required', 'array', 'min:1'],
            'checkout_lines.*' => ['required', 'integer', 'min:1', 'max:100'],
            'order_type' => ['required', Rule::enum(OnlineOrderType::class)],
            'packaging' => ['required', 'array'],
            'packaging.*' => ['required', 'string', 'regex:/\A(?:0|[1-9][0-9]{0,17})\.[a-f0-9]{64}\z/'],
            'intent' => ['nullable', 'in:review,place'],
            'packaging_preview' => ['required_if:intent,place', 'nullable', 'string', 'max:65535'],
            'fulfilment_method' => ['required', 'in:PICKUP,DELIVERY'],
            'outlet_id' => ['required', 'integer', 'min:1'],
            'requested_fulfilment_date' => ['required', 'date_format:Y-m-d'],
            'delivery_method_id' => ['exclude_unless:fulfilment_method,DELIVERY', 'required', 'integer', 'min:1'],
            'delivery_quote' => ['exclude_unless:fulfilment_method,DELIVERY', 'required', 'regex:/\A[a-f0-9]{64}\z/'],
            'delivery_preview' => ['nullable', 'string', 'max:90'],
            'address' => ['exclude_unless:fulfilment_method,DELIVERY', 'required', 'array:line1,line2,city,postal_code,instructions'],
            'address.line1' => ['exclude_unless:fulfilment_method,DELIVERY', 'required', 'string', 'max:200'],
            'address.line2' => ['exclude_unless:fulfilment_method,DELIVERY', 'nullable', 'string', 'max:200'],
            'address.city' => ['exclude_unless:fulfilment_method,DELIVERY', 'required', 'string', 'max:120'],
            'address.postal_code' => ['exclude_unless:fulfilment_method,DELIVERY', 'nullable', 'string', 'max:16'],
            'address.instructions' => ['exclude_unless:fulfilment_method,DELIVERY', 'nullable', 'string', 'max:500'],
        ]);
        $checkoutInput = ['order_type', 'packaging', 'fulfilment_method', 'outlet_id', 'requested_fulfilment_date', 'delivery_method_id', 'address'];
        $submittedLines = $this->normalizeSubmittedLines($data['checkout_lines']);
        $packagingIds = array_map(fn ($token) => (int) strstr($token, '.', true), $data['packaging']);
        ksort($packagingIds, SORT_NUMERIC);
        if (array_keys($packagingIds) !== array_keys($submittedLines)) {
            throw ValidationException::withMessages(['packaging' => 'Choose packaging for each cart item.']);
        }

        $existingOrder = $this->existingOrder($data['submission_key']);

        if ($existingOrder !== null) {
            return $this->returnExistingOrder($existingOrder, $data, $submittedLines, $packagingIds, $profile);
        }
        if ($data['requested_fulfilment_date'] < $fulfilment->today()) {
            throw ValidationException::withMessages(['requested_fulfilment_date' => 'Choose today or a future requested date.']);
        }

        $cart = $this->cartContents();
        $review = session(self::REVIEW_KEY);

        if (
            $cart === []
            || array_keys($submittedLines) !== array_keys($cart)
            || $data['cart_id'] !== session(self::CART_ID_KEY)
            || ! is_array($review)
            || ! isset($review['lines'], $review['token'])
            || ! hash_equals((string) $review['token'], $data['review_token'])
            || $this->snapshotQuantities($review['lines']) !== $cart
        ) {
            return redirect()
                ->route('catalog.cart')
                ->with('cart_notice', 'Your cart changed. Review it again before checkout.');
        }

        if ($submittedLines !== $cart) {
            $this->saveCart($submittedLines);
            $this->invalidateReview();

            return redirect()->route('catalog.checkout')->withInput($request->only($checkoutInput))
                ->with('packaging_notice', 'Quantities updated. Review the recalculated order total.')
                ->with('packaging_reviewed', true);
        }

        try {
            $result = DB::transaction(function () use ($cart, $review, $data, $profile, $packaging, $packagingIds, $fulfilment): array {
                $variantIds = array_keys($cart);
                sort($variantIds, SORT_NUMERIC);

                DB::table('product_variants')
                    ->whereIn('variant_id', $variantIds)
                    ->orderBy('variant_id')
                    ->lockForUpdate()
                    ->get(['variant_id']);

                $lines = $this->cartDetails($cart);
                $currentSnapshot = $this->snapshot($lines);
                $changes = $this->reviewChanges($review['lines'], $currentSnapshot, $lines);

                if ($changes !== []) {
                    return [
                        'status' => 'review',
                        'changes' => $changes,
                        'snapshot' => $currentSnapshot,
                    ];
                }

                $unavailable = array_values(array_filter($lines, fn ($line) => ! $line['available']));

                if ($unavailable !== []) {
                    return [
                        'status' => 'unavailable',
                        'lines' => $unavailable,
                        'snapshot' => $currentSnapshot,
                    ];
                }

                $options = $packaging->options($variantIds, lock: true);
                $snapshots = [];
                foreach ($cart as $variant => $quantity) {
                    $option = $options[$variant][$packagingIds[$variant]] ?? null;
                    if ($option === null || ! hash_equals($option['token'], $data['packaging'][$variant])) {
                        return ['status' => 'packaging_changed'];
                    }
                    $snapshots[$variant] = $packaging->snapshot($option, $quantity);
                }

                $fulfilmentSnapshot = $fulfilment->snapshot($data, $variantIds);
                if ($fulfilmentSnapshot === null) {
                    return ['status' => 'fulfilment_changed'];
                }

                if (($data['intent'] ?? null) === 'review' || (($data['intent'] ?? null) === 'place'
                    && ($data['packaging_preview'] !== implode('|', $data['packaging'])
                        || ($data['fulfilment_method'] === 'DELIVERY'
                            && ($data['delivery_preview'] ?? '') !== $data['delivery_method_id'].'.'.$data['delivery_quote'])))) {
                    return ['status' => 'packaging_reviewed'];
                }

                $productSubtotal = $this->cartTotalCents($lines);
                $packagingTotal = array_sum(array_column($snapshots, 'packaging_charge_minor'));
                $reference = 'ORD-'.Str::uuid();
                $orderId = DB::table('customer_orders')->insertGetId([
                    'order_reference' => $reference,
                    'submission_key' => $data['submission_key'],
                    'customer_profile_id' => $profile->customer_profile_id,
                    'customer_name' => $profile->name,
                    'customer_phone' => $profile->phone,
                    'status' => 'SUBMITTED',
                    'submitted_at' => now(),
                    'order_type' => $data['order_type'],
                    'product_subtotal_minor' => $productSubtotal,
                    'packaging_total_minor' => $packagingTotal,
                    'grand_total_minor' => $productSubtotal + $packagingTotal + $fulfilmentSnapshot['delivery_charge_minor'],
                ] + $fulfilmentSnapshot, 'order_id');

                DB::table('customer_order_lines')->insert(array_map(
                    fn ($line) => [
                        'order_id' => $orderId,
                        'variant_id' => $line['variant_id'],
                        'quantity_ordered' => $line['quantity'],
                        'selling_unit_price' => $line['unit_price'],
                    ] + $snapshots[$line['variant_id']],
                    $lines,
                ));

                return [
                    'status' => 'created',
                    'order_reference' => $reference,
                    'order_status' => 'SUBMITTED',
                ];
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $existingOrder = $this->existingOrder($data['submission_key']);

            if ($existingOrder === null) {
                throw $exception;
            }

            return $this->returnExistingOrder($existingOrder, $data, $submittedLines, $packagingIds, $profile);
        }

        if (in_array($result['status'], ['packaging_changed', 'packaging_reviewed', 'fulfilment_changed'], true)) {
            return redirect()->route('catalog.checkout')->withInput($request->only($checkoutInput))
                ->with('packaging_notice', match ($result['status']) {
                    'packaging_changed' => 'A packaging price, capacity, or option changed. Review the updated selections and total.',
                    'fulfilment_changed' => 'Your outlet, requested date, or delivery option is no longer valid at the reviewed price. Review the available choices and total.',
                    default => 'Review the total below before placing your order.',
                })
                ->with('packaging_reviewed', true);
        }

        if ($result['status'] === 'review') {
            $this->saveReview($result['snapshot']);

            return redirect()
                ->route('catalog.cart')
                ->with('cart_review_changes', $result['changes']);
        }

        if ($result['status'] === 'unavailable') {
            $this->saveReview($result['snapshot']);

            return redirect()
                ->route('catalog.cart')
                ->with('cart_unavailable', array_column($result['lines'], 'name'));
        }

        $this->clearCartIfUnchanged($submittedLines, $data['cart_id']);

        return redirect()
            ->route('catalog.confirmation')
            ->with([
                'order_reference' => $result['order_reference'],
                'order_status' => $result['order_status'],
            ]);
    }

    private function cartContents(): array
    {
        $cart = session(self::CART_KEY, []);

        if (! is_array($cart)) {
            return [];
        }

        $normalized = [];

        foreach ($cart as $variantId => $quantity) {
            $id = filter_var((string) $variantId, FILTER_VALIDATE_INT);
            $amount = filter_var($quantity, FILTER_VALIDATE_INT);

            if ($id !== false && $id > 0 && $amount !== false && $amount >= 1 && $amount <= 100) {
                $normalized[$id] = $amount;
            }
        }

        ksort($normalized, SORT_NUMERIC);

        return $normalized;
    }

    private function cartDetails(array $cart): array
    {
        if ($cart === []) {
            return [];
        }

        $variantIds = array_keys($cart);
        $knownVariants = DB::table('product_variants as v')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->whereIn('v.variant_id', $variantIds)
            ->get([
                'v.variant_id',
                'p.name as product_name',
                'p.is_active as product_is_active',
                'v.weight_grams',
            ])
            ->keyBy('variant_id');
        $pricedVariants = CurrentCatalogVariants::menu()
            ->whereIn('v.variant_id', $variantIds)
            ->get()
            ->keyBy('variant_id');
        $lines = [];

        foreach ($cart as $variantId => $quantity) {
            $known = $knownVariants->get($variantId);
            $priced = $pricedVariants->get($variantId);
            $available = $known !== null
                && (bool) $known->product_is_active
                && $priced !== null;
            $weight = $known === null ? null : (string) $known->weight_grams;

            if ($weight !== null && str_contains($weight, '.')) {
                $weight = rtrim(rtrim($weight, '0'), '.');
            }

            $unitPrice = $available ? $this->normalizeUnitPrice((string) $priced->unit_price) : null;

            $lines[] = [
                'variant_id' => $variantId,
                'name' => $known?->product_name ?? 'Unavailable catalog item',
                'weight' => $weight,
                'quantity' => $quantity,
                'available' => $available,
                'unit_price' => $unitPrice,
                'line_total' => $unitPrice === null
                    ? null
                    : $this->formatCents($this->priceToCents($unitPrice) * $quantity),
            ];
        }

        return $lines;
    }

    private function snapshot(array $lines): array
    {
        $snapshot = [];

        foreach ($lines as $line) {
            $snapshot[$line['variant_id']] = [
                'quantity' => $line['quantity'],
                'unit_price' => $line['unit_price'],
                'available' => $line['available'],
            ];
        }

        ksort($snapshot, SORT_NUMERIC);

        return $snapshot;
    }

    private function snapshotQuantities(array $snapshot): array
    {
        $quantities = [];

        foreach ($snapshot as $variantId => $line) {
            $quantities[(int) $variantId] = (int) $line['quantity'];
        }

        ksort($quantities, SORT_NUMERIC);

        return $quantities;
    }

    private function reviewToken(array $snapshot): string
    {
        return hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR));
    }

    private function saveReview(array $snapshot): void
    {
        session()->put(self::REVIEW_KEY, [
            'lines' => $snapshot,
            'token' => $this->reviewToken($snapshot),
        ]);
    }

    private function reviewChanges(array $reviewed, array $current, array $lines): array
    {
        $lineNames = [];

        foreach ($lines as $line) {
            $lineNames[$line['variant_id']] = $line['name'];
        }

        $changes = [];

        foreach ($current as $variantId => $line) {
            $previous = $reviewed[$variantId] ?? null;

            if (
                $previous === null
                || $previous['available'] !== $line['available']
                || $previous['unit_price'] !== $line['unit_price']
            ) {
                $changes[] = [
                    'name' => $lineNames[$variantId] ?? 'Catalog item',
                    'previous_price' => $previous['unit_price'] ?? null,
                    'current_price' => $line['unit_price'],
                    'unavailable' => ! $line['available'],
                ];
            }
        }

        return $changes;
    }

    private function normalizeSubmittedLines(array $lines): array
    {
        $normalized = [];

        foreach ($lines as $variantId => $quantity) {
            $id = filter_var((string) $variantId, FILTER_VALIDATE_INT);

            if ($id === false || $id < 1 || array_key_exists($id, $normalized)) {
                throw ValidationException::withMessages([
                    'checkout_lines' => 'The submitted cart lines are invalid. Review your cart again.',
                ]);
            }

            $normalized[$id] = (int) $quantity;
        }

        ksort($normalized, SORT_NUMERIC);

        return $normalized;
    }

    private function existingOrder(string $submissionKey): ?object
    {
        return DB::table('customer_orders')
            ->where('submission_key', $submissionKey)
            ->first([
                'order_id',
                'order_reference',
                'customer_profile_id',
                'status',
                'order_type',
                'fulfilment_method', 'fulfilling_outlet_id', 'requested_fulfilment_date', 'delivery_address', 'delivery_method_id',
            ]);
    }

    private function returnExistingOrder(
        object $order,
        array $data,
        array $submittedLines,
        array $packagingIds,
        object $profile,
    ): RedirectResponse {
        $records = DB::table('customer_order_lines')
            ->where('order_id', $order->order_id)
            ->orderBy('variant_id')
            ->get(['variant_id', 'quantity_ordered', 'packaging_option_id']);
        $existingPackaging = $records->mapWithKeys(fn ($line) => [(int) $line->variant_id => (int) $line->packaging_option_id])->all();
        $existingLines = $records
            ->mapWithKeys(fn ($line) => [(int) $line->variant_id => (int) $line->quantity_ordered])
            ->all();
        ksort($existingLines, SORT_NUMERIC);

        if (
            (int) $order->customer_profile_id !== (int) $profile->customer_profile_id
            || $existingLines !== $submittedLines
            || $order->order_type !== $data['order_type']
            || $existingPackaging !== $packagingIds
            || $order->fulfilment_method !== $data['fulfilment_method']
            || (int) $order->fulfilling_outlet_id !== (int) $data['outlet_id']
            || $order->requested_fulfilment_date !== $data['requested_fulfilment_date']
            || (int) $order->delivery_method_id !== (int) ($data['delivery_method_id'] ?? 0)
            || ($data['fulfilment_method'] === 'DELIVERY'
                && json_decode($order->delivery_address ?? '{}', true) != json_decode(CheckoutFulfilment::addressJson($data), true))
        ) {
            throw ValidationException::withMessages([
                'submission_key' => 'This checkout key was already used with different details. Start a new checkout.',
            ]);
        }

        $this->clearCartIfUnchanged($submittedLines, $data['cart_id']);

        return redirect()
            ->route('catalog.confirmation')
            ->with([
                'order_reference' => $order->order_reference,
                'order_status' => $order->status,
            ]);
    }

    private function authenticatedCustomerProfile(Request $request): ?object
    {
        $user = $request->user();

        if ($user === null) {
            return null;
        }

        abort_unless(AccountAccess::allows($user, 'CUSTOMER'), 403);

        $profile = DB::table('customer_profiles')
            ->where('user_id', $user->user_id)
            ->first(['customer_profile_id', 'name', 'phone']);

        abort_if($profile === null, 403);

        return $profile;
    }

    private function clearCartIfUnchanged(array $submittedLines, string $cartId): void
    {
        if (
            $this->cartContents() === $submittedLines
            && session(self::CART_ID_KEY) === $cartId
        ) {
            session()->forget([
                self::CART_KEY,
                self::REVIEW_KEY,
                self::SUBMISSION_KEY,
                self::CART_ID_KEY,
            ]);
        }
    }

    private function saveCart(array $cart): void
    {
        if ($cart === []) {
            session()->forget(self::CART_KEY);
        } else {
            ksort($cart, SORT_NUMERIC);
            session()->put(self::CART_KEY, $cart);
        }
    }

    private function invalidateReview(): void
    {
        session()->forget([
            self::REVIEW_KEY,
            self::SUBMISSION_KEY,
            self::CART_ID_KEY,
        ]);
    }

    private function routeVariantId(string $variantId): int
    {
        $id = filter_var($variantId, FILTER_VALIDATE_INT);

        abort_if($id === false || $id < 1, 404);

        return $id;
    }

    private function normalizeUnitPrice(string $price): string
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');
        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 2, '0');
    }

    private function priceToCents(string $price): int
    {
        [$whole, $fraction] = explode('.', $this->normalizeUnitPrice($price), 2);

        return ((int) $whole * 100) + (int) $fraction;
    }

    private function cartTotalCents(array $lines): int
    {
        return array_sum(array_map(
            fn ($line) => $line['available']
                ? $this->priceToCents($line['unit_price']) * $line['quantity']
                : 0,
            $lines,
        ));
    }

    private function formatCents(int $cents): string
    {
        return number_format(intdiv($cents, 100), 0, '.', ',')
            .'.'
            .str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
