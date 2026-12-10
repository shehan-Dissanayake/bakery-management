<?php

namespace App\Http\Controllers;

use App\Queries\CurrentCatalogVariants;
use App\Queries\OutletInventory;
use App\Services\DiningTableAvailability;
use App\Services\PosSaleRecorder;
use App\Support\SriLankanMobilePhone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class WalkInCheckoutController extends Controller
{
    public function create(Request $request, DiningTableAvailability $tableAvailability): View
    {
        $user = $this->authorizeUser($request);
        $filters = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
            'booking_id' => ['nullable', 'integer', 'min:1'],
            'section' => ['nullable', 'in:sale,tables,waiting,recent'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ]);
        $section = $filters['section'] ?? 'sale';
        $bookingId = isset($filters['booking_id']) ? (int) $filters['booking_id'] : null;
        $booking = $bookingId === null
            ? null
            : DB::table('dine_in_bookings as b')
                ->leftJoin('dining_tables as t', 't.dining_table_id', '=', 'b.dining_table_id')
                ->where('b.booking_id', $bookingId)
                ->first([
                    'b.booking_id',
                    'b.outlet_id',
                    'b.customer_profile_id',
                    'b.party_name',
                    'b.party_size',
                    'b.status',
                    'b.dining_table_id',
                    't.table_label',
                ]);

        abort_if($bookingId !== null && $booking === null, 404);
        abort_if($booking !== null && $booking->status !== 'SEATED', 404);

        $historical = $section === 'recent' && $booking === null && $user->role === 'BUSINESS_OWNER';
        $requestedOutlet = isset($filters['outlet_id']) ? (int) $filters['outlet_id'] : null;
        $outletId = $historical ? $requestedOutlet : $this->resolveOutletId($user, $requestedOutlet, $booking);
        $selectedOutlet = $outletId === null ? null : DB::table('outlets')->where('outlet_id', $outletId)
            ->first(['outlet_name', 'is_active']);
        abort_if($outletId !== null && $selectedOutlet === null, 404);
        $outlets = $user->role === 'BUSINESS_OWNER'
            ? DB::table('outlets')
                ->when(! $historical, fn ($query) => $query->where('is_active', true))
                ->orderBy('outlet_name')
                ->get(['outlet_id', 'outlet_name', 'is_active'])
            : collect();
        $catalogVariants = collect();
        $availableTables = collect();
        $lookup = null;
        $tables = collect();
        $waiting = collect();
        $sales = collect();

        if ($outletId !== null && $section === 'sale') {
            $inventory = OutletInventory::byOutlet($outletId)->get($outletId);
            $catalogVariants = CurrentCatalogVariants::query()
                ->addSelect('v.sku')
                ->orderBy('p.name')
                ->orderBy('v.weight_grams')
                ->orderBy('v.variant_id')
                ->get()
                ->map(function ($variant) use ($inventory) {
                    $stock = $inventory?->variants->get($variant->variant_id);
                    $variant->available_quantity = (int) ($stock?->available_quantity ?? 0);
                    $variant->formatted_weight = $this->formatWeight((string) $variant->weight_grams);
                    $variant->unit_price_minor_units = $this->priceToMinorUnits((string) $variant->unit_price);
                    $variant->formatted_unit_price = $this->formatMinorUnits($variant->unit_price_minor_units);

                    return $variant;
                });

            if ($booking === null) {
                $availableTables = $tableAvailability->availableAt($outletId);
            }

            $lookup = $this->lookupForView($outletId, $booking);
        }

        if ($outletId !== null && $section === 'tables') {
            $tables = $tableAvailability->tablesAt($outletId);
            $bookingIds = $tables->pluck('current_booking_id')->filter()->unique();
            $receipts = $bookingIds->isEmpty() ? collect() : DB::table('pos_sales')->where('outlet_id', $outletId)
                ->whereIn('dine_in_booking_id', $bookingIds)->pluck('sale_id', 'dine_in_booking_id');
            foreach ($tables as $table) {
                $table->sale_id = $receipts->get($table->current_booking_id);
            }
        }

        if ($outletId !== null && $section === 'waiting') {
            $waiting = $tableAvailability->waitingAt($outletId);
            $availableTables = $tableAvailability->availableAt($outletId);
        }

        if ($outletId !== null && $section === 'recent') {
            $sales = DB::table('pos_sales as s')
                ->join('customer_profiles as c', 'c.customer_profile_id', '=', 's.customer_profile_id')
                ->where('s.outlet_id', $outletId)
                ->where('s.pos_transaction_ref', 'like', 'WALKIN-%')
                ->orderByDesc('s.sold_at')->orderByDesc('s.sale_id')
                ->limit(20)->get(['s.sale_id', 's.sold_at', 's.dine_in_booking_id', 'c.name']);
        }

        return view('walk-in.checkout', [
            'isOwner' => $user->role === 'BUSINESS_OWNER',
            'outlets' => $outlets,
            'selectedOutletId' => $outletId,
            'selectedOutletName' => $selectedOutlet?->outlet_name,
            'selectedOutletActive' => (bool) $selectedOutlet?->is_active,
            'booking' => $booking,
            'partySize' => $filters['party_size'] ?? null,
            'catalogVariants' => $catalogVariants,
            'availableTables' => $availableTables,
            'lookup' => $lookup,
            'section' => $section,
            'tables' => $tables,
            'waiting' => $waiting,
            'sales' => $sales,
        ]);
    }

    public function lookupCustomer(Request $request): RedirectResponse
    {
        $user = $this->authorizeUser($request);
        $data = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
            'booking_id' => ['nullable', 'integer', 'min:1'],
            'phone' => ['required', 'string', 'max:32'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ]);
        $booking = $this->findSeatedBooking(
            isset($data['booking_id']) ? (int) $data['booking_id'] : null,
        );
        $outletId = $this->resolveOutletId(
            $user,
            isset($data['outlet_id']) ? (int) $data['outlet_id'] : null,
            $booking,
        );

        if ($outletId === null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Select an active outlet first.',
            ]);
        }

        $normalizedPhone = SriLankanMobilePhone::normalize($data['phone']);

        if ($normalizedPhone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a Sri Lankan mobile number in 07XXXXXXXX or +947XXXXXXXX format.',
            ]);
        }

        $profile = DB::table('customer_profiles')
            ->where('normalized_phone', $normalizedPhone)
            ->first(['customer_profile_id']);

        if (
            $booking !== null
            && $booking->customer_profile_id !== null
            && ($profile === null || (int) $profile->customer_profile_id !== (int) $booking->customer_profile_id)
        ) {
            throw ValidationException::withMessages([
                'phone' => 'Use the phone number linked to this dine-in customer.',
            ]);
        }

        session()->put('walk_in_checkout_lookup', [
            'outlet_id' => $outletId,
            'booking_id' => $booking?->booking_id,
            'normalized_phone' => $normalizedPhone,
            'customer_profile_id' => $profile?->customer_profile_id,
        ]);

        return redirect()
            ->route('walk-in.checkout', array_filter([
                'outlet_id' => $outletId,
                'booking_id' => $booking?->booking_id,
                'party_size' => $data['party_size'] ?? null,
            ], static fn ($value) => $value !== null));
    }

    public function selectCustomer(Request $request): RedirectResponse
    {
        $user = $this->authorizeUser($request);
        $data = $request->validate([
            'outlet_id' => ['required', 'integer', 'min:1'],
            'booking_id' => ['nullable', 'integer', 'min:1'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'action' => ['required', 'in:register,select,change'],
            'name' => ['required_if:action,register', 'nullable', 'string', 'max:150'],
            'phone' => ['required_if:action,register', 'nullable', 'string', 'max:32'],
        ]);
        $booking = $this->findSeatedBooking(isset($data['booking_id']) ? (int) $data['booking_id'] : null);
        $outletId = $this->resolveOutletId($user, (int) $data['outlet_id'], $booking);
        abort_if($booking?->customer_profile_id !== null, 403);
        $bookingId = $booking === null ? null : (int) $booking->booking_id;
        $redirect = redirect()->route('walk-in.checkout', [
            'outlet_id' => $outletId, 'booking_id' => $bookingId, 'party_size' => $data['party_size'] ?? null,
        ]);

        $lookup = $this->requireLookupState($outletId, $bookingId);
        if ($data['action'] === 'change') {
            session()->forget('walk_in_checkout_lookup');

            return $redirect;
        }

        $registering = $data['action'] === 'register';
        $profileId = $lookup['customer_profile_id'] ?? null;
        if ($registering && SriLankanMobilePhone::normalize($data['phone']) !== $lookup['normalized_phone']) {
            throw ValidationException::withMessages(['phone' => 'Look up this phone number before registering it.']);
        }
        if ($registering === ($profileId !== null)) {
            throw ValidationException::withMessages(['phone' => 'Look up the phone again and select the matching customer or register a new one.']);
        }

        try {
            $profile = DB::transaction(function () use ($user, $outletId, $lookup, $profileId, $data): object {
                $this->lockActiveOutlet($user, $outletId);

                return $this->resolveCustomerProfile($lookup, $profileId, trim($data['name'] ?? ''));
            }, 3);
        } catch (UniqueConstraintViolationException) {
            $this->refreshLookupWithMatchingProfile($lookup);

            throw ValidationException::withMessages(['phone' => 'A customer already uses this number. Review the existing profile before continuing.']);
        }

        session()->put('walk_in_checkout_lookup', array_replace($lookup, [
            'customer_profile_id' => (int) $profile->customer_profile_id, 'confirmed' => true,
        ]));

        return $redirect;
    }

    public function review(Request $request): RedirectResponse
    {
        $user = $this->authorizeUser($request);
        $data = $request->validate([
            'outlet_id' => ['required', 'integer', 'min:1'],
            'booking_id' => ['nullable', 'integer', 'min:1'],
            'order_type' => ['required', 'in:TAKEAWAY,DINE_IN'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'dining_table_id' => ['nullable', 'integer', 'min:1'],
            'confirm_profile' => ['sometimes', 'accepted'],
            'new_customer_name' => ['nullable', 'string', 'max:150'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.variant_id' => ['required', 'integer', 'min:1'],
            'lines.*.quantity' => ['required', 'integer', 'min:0', 'max:65535'],
        ]);
        $booking = $this->findSeatedBooking(
            isset($data['booking_id']) ? (int) $data['booking_id'] : null,
        );
        $outletId = $this->resolveOutletId($user, (int) $data['outlet_id'], $booking);

        if ($outletId === null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Select an active outlet.',
            ]);
        }

        $this->ensureAuthorizedOutlet($user, $outletId);
        $bookingId = $booking === null ? null : (int) $booking->booking_id;
        if ($bookingId !== null && DB::table('pos_sales')->where('dine_in_booking_id', $bookingId)->exists()) {
            throw ValidationException::withMessages(['booking_id' => 'This visit has already been checked out.']);
        }

        if ($booking !== null && $data['order_type'] !== 'DINE_IN') {
            throw ValidationException::withMessages([
                'order_type' => 'A seated dine-in visit must be checked out as dine-in.',
            ]);
        }

        $partySize = $booking === null
            ? (isset($data['party_size']) ? (int) $data['party_size'] : null)
            : (int) $booking->party_size;
        $tableId = $booking === null
            ? (isset($data['dining_table_id']) ? (int) $data['dining_table_id'] : null)
            : (int) $booking->dining_table_id;

        if ($data['order_type'] === 'DINE_IN') {
            if ($partySize === null || $tableId === null) {
                throw ValidationException::withMessages([
                    'party_size' => 'Choose the number of guests and an available table.',
                ]);
            }

            if ($booking === null) {
                $this->validateAvailableTable($outletId, $tableId, $partySize);
            }
        } elseif ($booking === null && (isset($data['party_size']) || isset($data['dining_table_id']))) {
            throw ValidationException::withMessages([
                'order_type' => 'Takeaway does not use a table or guest count.',
            ]);
        }

        $positiveLines = collect($data['lines'])
            ->filter(fn ($line) => (int) $line['quantity'] > 0)
            ->groupBy(fn ($line) => (int) $line['variant_id'])
            ->map(function ($variantLines, $variantId) {
                $quantity = (int) $variantLines->sum(fn ($line) => (int) $line['quantity']);

                if ($quantity > 65535) {
                    throw ValidationException::withMessages([
                        'lines' => 'A variant quantity cannot exceed 65,535.',
                    ]);
                }

                return [
                    'variant_id' => (int) $variantId,
                    'quantity' => $quantity,
                ];
            })
            ->values()
            ->all();

        if ($positiveLines === []) {
            throw ValidationException::withMessages([
                'lines' => 'Enter a quantity for at least one product variant.',
            ]);
        }

        $variantIds = collect($positiveLines)->pluck('variant_id');
        $prices = CurrentCatalogVariants::query()
            ->whereIn('v.variant_id', $variantIds)
            ->get()
            ->keyBy('variant_id');

        if ($prices->count() !== $variantIds->unique()->count()) {
            throw ValidationException::withMessages([
                'lines' => 'One or more selected variants are no longer available in the catalog.',
            ]);
        }

        $inventory = OutletInventory::byOutlet($outletId)->get($outletId);
        $reviewLines = [];
        $totalMinorUnits = 0;

        foreach ($positiveLines as $line) {
            $variant = $prices->get($line['variant_id']);
            $availableQuantity = (int) ($inventory?->variants->get($line['variant_id'])?->available_quantity ?? 0);

            if ($line['quantity'] > $availableQuantity) {
                throw ValidationException::withMessages([
                    'lines' => $variant->name.' has only '.$availableQuantity.' unreserved units available at this outlet.',
                ]);
            }

            $unitPrice = $this->normalizePrice((string) $variant->unit_price);
            $unitPriceMinorUnits = $this->priceToMinorUnits($unitPrice);
            $lineTotalMinorUnits = $unitPriceMinorUnits * $line['quantity'];
            $totalMinorUnits += $lineTotalMinorUnits;

            if ($totalMinorUnits > 999999999999) {
                throw ValidationException::withMessages([
                    'lines' => 'The sale total exceeds the supported amount.',
                ]);
            }

            $reviewLines[] = [
                'variant_id' => $line['variant_id'],
                'product_name' => $variant->name,
                'weight_grams' => $this->formatWeight((string) $variant->weight_grams),
                'quantity' => $line['quantity'],
                'actual_unit_price' => $unitPrice,
                'unit_price_minor_units' => $unitPriceMinorUnits,
                'line_total_minor_units' => $lineTotalMinorUnits,
            ];
        }

        $lookup = $this->lookupForCheckout(
            $outletId,
            $booking,
            isset($data['confirm_profile']),
            trim((string) ($data['new_customer_name'] ?? '')),
        );
        $token = (string) Str::uuid();
        $review = [
            'token' => $token,
            'user_id' => (int) $user->getAuthIdentifier(),
            'outlet_id' => $outletId,
            'booking_id' => $bookingId,
            'customer_profile_id' => $booking?->customer_profile_id
                ?? ($lookup['customer_profile_id'] ?? null),
            'lookup' => $lookup,
            'order_type' => $data['order_type'],
            'party_size' => $partySize,
            'dining_table_id' => $tableId,
            'lines' => $reviewLines,
            'total_minor_units' => $totalMinorUnits,
        ];
        $reviews = session('walk_in_sale_reviews', []);
        $reviews[$token] = $review;
        session()->put('walk_in_sale_reviews', $reviews);

        return redirect()->route('walk-in.checkout.review', ['token' => $token]);
    }

    public function showReview(Request $request, string $token): View
    {
        $user = $this->authorizeUser($request);
        $review = session("walk_in_sale_reviews.$token");

        abort_unless(
            is_array($review)
            && ($review['token'] ?? null) === $token
            && (int) ($review['user_id'] ?? 0) === (int) $user->getAuthIdentifier(),
            404,
        );
        $this->ensureAuthorizedOutlet($user, (int) $review['outlet_id']);

        return view('walk-in.review', [
            'review' => $review,
            'customer' => $review['customer_profile_id'] === null ? null : DB::table('customer_profiles')
                ->where('customer_profile_id', $review['customer_profile_id'])->first(['name', 'phone']),
            'outlet' => DB::table('outlets')->where('outlet_id', $review['outlet_id'])->first(['outlet_name']),
            'booking' => $review['booking_id'] === null
                ? null
                : DB::table('dine_in_bookings as b')
                    ->leftJoin('dining_tables as t', 't.dining_table_id', '=', 'b.dining_table_id')
                    ->leftJoin('customer_profiles as cp', 'cp.customer_profile_id', '=', 'b.customer_profile_id')
                    ->where('b.booking_id', $review['booking_id'])
                    ->first([
                        'b.booking_id',
                        'b.status',
                        'b.party_size',
                        'b.party_name',
                        't.table_label',
                        'cp.name as customer_name',
                        'cp.phone as customer_phone',
                    ]),
            'total' => $this->formatMinorUnits((int) $review['total_minor_units']),
            'lines' => collect($review['lines'])->map(function ($line) {
                $line['formatted_unit_price'] = $this->formatMinorUnits((int) $line['unit_price_minor_units']);
                $line['formatted_line_total'] = $this->formatMinorUnits((int) $line['line_total_minor_units']);

                return $line;
            }),
        ]);
    }

    public function storeWaitingList(Request $request, DiningTableAvailability $tableAvailability): RedirectResponse
    {
        return $this->startVisit($request, $tableAvailability, false);
    }

    public function seat(Request $request, DiningTableAvailability $tableAvailability): RedirectResponse
    {
        return $this->startVisit($request, $tableAvailability, true);
    }

    private function startVisit(Request $request, DiningTableAvailability $tableAvailability, bool $seat): RedirectResponse
    {
        $user = $this->authorizeUser($request);
        $data = $request->validate([
            'outlet_id' => ['required', 'integer', 'min:1'],
            'party_size' => ['required', 'integer', 'min:1', 'max:65535'],
            'confirm_profile' => ['sometimes', 'accepted'],
            'new_customer_name' => ['nullable', 'string', 'max:150'],
        ]);
        $tableId = $seat ? (int) $request->validate(['dining_table_id' => ['required', 'integer', 'min:1']])['dining_table_id'] : null;
        $outletId = $this->resolveOutletId($user, (int) $data['outlet_id'], null);

        if ($outletId === null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Select an active outlet.',
            ]);
        }

        $lookup = $this->requireLookupState($outletId, null);
        $newName = trim((string) ($data['new_customer_name'] ?? ''));
        $profileId = $lookup['customer_profile_id'] ?? null;

        if ($profileId !== null && ! ($lookup['confirmed'] ?? false) && ! isset($data['confirm_profile'])) {
            throw ValidationException::withMessages([
                'confirm_profile' => 'Confirm the matching customer profile before starting the visit.',
            ]);
        }

        if ($profileId === null && $newName === '') {
            throw ValidationException::withMessages([
                'new_customer_name' => 'Enter the customer name to create a profile.',
            ]);
        }

        try {
            $bookingId = DB::transaction(function () use ($outletId, $user, $data, $lookup, $newName, $profileId, $tableId, $tableAvailability): int {
                $this->lockActiveOutlet($user, $outletId);
                $profile = $this->resolveCustomerProfile($lookup, $profileId, $newName);
                $table = $tableId === null ? null : $tableAvailability->lockAvailableTable($outletId, $tableId, (int) $data['party_size']);

                return $this->recordVisit($outletId, (int) $user->user_id, $profile, (int) $data['party_size'], $table?->dining_table_id);
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $this->refreshLookupWithMatchingProfile($lookup);

            throw ValidationException::withMessages([
                'new_customer_name' => 'A profile was just created for this number. Review its name before continuing.',
            ]);
        }

        session()->forget('walk_in_checkout_lookup');

        if ($seat) {
            return redirect()->route('walk-in.checkout', ['outlet_id' => $outletId, 'booking_id' => $bookingId])
                ->with('status', 'Customer seated. Continue the sale now or resume it from Tables and visits.');
        }

        return redirect()
            ->route('walk-in.checkout', ['outlet_id' => $outletId, 'section' => 'waiting'])
            ->with('status', 'Customer added to the waiting list. Seat them when a table is available, then continue checkout from the occupied table.');
    }

    private function recordVisit(int $outletId, int $actorId, object $profile, int $partySize, ?int $tableId): int
    {
        $now = now();

        return (int) DB::table('dine_in_bookings')->insertGetId([
            'outlet_id' => $outletId,
            'dining_table_id' => $tableId,
            'customer_profile_id' => $profile->customer_profile_id,
            'party_name' => $profile->name,
            'party_size' => $partySize,
            'status' => $tableId === null ? 'WAITING' : 'SEATED',
            'created_by' => $actorId,
            'seated_by' => $tableId === null ? null : $actorId,
            'seated_at' => $tableId === null ? null : $now,
            'created_at' => $now,
            'updated_at' => $now,
        ], 'booking_id');
    }

    public function complete(
        Request $request,
        string $token,
        DiningTableAvailability $tableAvailability,
        PosSaleRecorder $saleRecorder,
    ): RedirectResponse {
        $user = $this->authorizeUser($request);
        $review = session("walk_in_sale_reviews.$token");

        abort_unless(
            is_array($review)
            && ($review['token'] ?? null) === $token
            && (int) ($review['user_id'] ?? 0) === (int) $user->getAuthIdentifier(),
            404,
        );
        $outletId = (int) $review['outlet_id'];
        $this->ensureAuthorizedOutlet($user, $outletId);
        $transactionReference = 'WALKIN-'.$token;

        try {
            $saleId = DB::transaction(function () use (
                $user,
                $review,
                $outletId,
                $transactionReference,
                $tableAvailability,
                $saleRecorder,
            ): int {
                $this->lockActiveOutlet($user, $outletId);
                $existingSale = DB::table('pos_sales')
                    ->where('outlet_id', $outletId)
                    ->where('pos_transaction_ref', $transactionReference)
                    ->lockForUpdate()
                    ->first([
                        'sale_id',
                        'order_id',
                        'customer_profile_id',
                        'dine_in_booking_id',
                    ]);

                if ($existingSale !== null) {
                    if ($this->matchesExistingSale($existingSale, $review)) {
                        return (int) $existingSale->sale_id;
                    }

                    throw ValidationException::withMessages([
                        'sale' => 'This checkout token was already used for a different sale.',
                    ]);
                }

                $currentPrices = CurrentCatalogVariants::query()
                    ->whereIn('v.variant_id', collect($review['lines'])->pluck('variant_id'))
                    ->get()
                    ->keyBy('variant_id');

                foreach ($review['lines'] as $line) {
                    $currentPrice = $currentPrices->get($line['variant_id']);

                    if (
                        $currentPrice === null
                        || $this->normalizePrice((string) $currentPrice->unit_price) !== $line['actual_unit_price']
                    ) {
                        throw ValidationException::withMessages([
                            'price' => 'A retail price changed after review. Return to checkout and review the current total.',
                        ]);
                    }
                }

                $lookup = $review['lookup'];
                if ($lookup === null && $review['customer_profile_id'] !== null) {
                    $profile = DB::table('customer_profiles')
                        ->where('customer_profile_id', $review['customer_profile_id'])
                        ->lockForUpdate()
                        ->first(['customer_profile_id', 'name', 'phone']);

                    if ($profile === null) {
                        throw ValidationException::withMessages([
                            'customer_profile_id' => 'The customer profile linked to this visit is no longer available.',
                        ]);
                    }
                } else {
                    $profile = $this->resolveCustomerProfile(
                        $lookup,
                        $review['customer_profile_id'] ?? null,
                        (string) ($lookup['new_customer_name'] ?? ''),
                    );
                }
                $profileId = (int) $profile->customer_profile_id;
                $bookingId = null;

                if ($review['booking_id'] !== null) {
                    $booking = $tableAvailability->lockSeatedBooking(
                        $outletId,
                        (int) $review['booking_id'],
                    );
                    if (DB::table('pos_sales')->where('dine_in_booking_id', $booking->booking_id)->lockForUpdate()->exists()) {
                        throw ValidationException::withMessages(['booking_id' => 'This visit has already been checked out.']);
                    }

                    if (
                        $booking->customer_profile_id !== null
                        && (int) $booking->customer_profile_id !== $profileId
                    ) {
                        throw ValidationException::withMessages([
                            'customer_profile_id' => 'The selected customer does not match this dine-in visit.',
                        ]);
                    }

                    if ($booking->customer_profile_id === null) {
                        DB::table('dine_in_bookings')
                            ->where('booking_id', $booking->booking_id)
                            ->whereNull('customer_profile_id')
                            ->update([
                                'customer_profile_id' => $profileId,
                                'updated_at' => now(),
                            ]);
                    }

                    $bookingId = (int) $booking->booking_id;
                } elseif ($review['order_type'] === 'DINE_IN') {
                    $table = $tableAvailability->lockAvailableTable(
                        $outletId,
                        (int) $review['dining_table_id'],
                        (int) $review['party_size'],
                    );
                    $bookingId = $this->recordVisit($outletId, (int) $user->user_id, $profile, (int) $review['party_size'], (int) $table->dining_table_id);
                }

                $saleLines = collect($review['lines'])
                    ->map(fn ($line) => [
                        'variant_id' => (int) $line['variant_id'],
                        'quantity' => (int) $line['quantity'],
                        'actual_unit_price' => (string) $line['actual_unit_price'],
                    ])
                    ->all();

                return $saleRecorder->record(
                    outletId: $outletId,
                    transactionReference: $transactionReference,
                    soldAt: now()->format('Y-m-d H:i:s'),
                    lines: $saleLines,
                    customerProfileId: $profileId,
                    dineInBookingId: $bookingId,
                    reasonPrefix: 'Walk-in checkout',
                );
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (isset($review['lookup']) && is_array($review['lookup'])) {
                $this->refreshLookupWithMatchingProfile($review['lookup']);
            }

            throw ValidationException::withMessages([
                'customer_profile_id' => 'A profile was just created for this phone number. Look it up again and confirm the matching name before checkout.',
            ]);
        }

        return redirect()->route('walk-in.sales.show', ['sale_id' => $saleId]);
    }

    public function showSale(Request $request, int $sale_id): View
    {
        $user = $this->authorizeUser($request);
        $sale = DB::table('pos_sales as s')
            ->join('outlets as o', 'o.outlet_id', '=', 's.outlet_id')
            ->join('customer_profiles as cp', 'cp.customer_profile_id', '=', 's.customer_profile_id')
            ->leftJoin('dine_in_bookings as b', 'b.booking_id', '=', 's.dine_in_booking_id')
            ->leftJoin('dining_tables as t', 't.dining_table_id', '=', 'b.dining_table_id')
            ->where('s.sale_id', $sale_id)
            ->first([
                's.sale_id',
                's.outlet_id',
                's.sold_at',
                's.dine_in_booking_id',
                'o.outlet_name',
                'o.is_active as outlet_is_active',
                'cp.name as customer_name',
                'cp.phone as customer_phone',
                'b.status as booking_status',
                'b.party_size',
                't.table_label',
            ]);

        abort_if($sale === null, 404);
        if ($user->role === 'OUTLET_STAFF') {
            $this->ensureAuthorizedOutlet($user, (int) $sale->outlet_id);
        }

        $lines = DB::table('pos_sale_lines as sl')
            ->join('product_variants as v', 'v.variant_id', '=', 'sl.variant_id')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->where('sl.sale_id', $sale_id)
            ->orderBy('sl.sale_line_id')
            ->get([
                'p.name as product_name',
                'v.weight_grams',
                'sl.quantity_sold',
                'sl.actual_unit_price',
            ])
            ->map(function ($line) {
                $unitPriceMinorUnits = $this->priceToMinorUnits((string) $line->actual_unit_price);
                $lineTotalMinorUnits = $unitPriceMinorUnits * (int) $line->quantity_sold;
                $line->formatted_weight = $this->formatWeight((string) $line->weight_grams);
                $line->formatted_unit_price = $this->formatMinorUnits($unitPriceMinorUnits);
                $line->formatted_line_total = $this->formatMinorUnits($lineTotalMinorUnits);

                return $line;
            });
        $totalMinorUnits = (int) $lines->sum(fn ($line) => $this->priceToMinorUnits((string) $line->actual_unit_price) * (int) $line->quantity_sold);

        return view('walk-in.confirmation', [
            'sale' => $sale,
            'saleNumber' => 'SALE-'.str_pad((string) $sale->sale_id, 5, '0', STR_PAD_LEFT),
            'lines' => $lines,
            'total' => $this->formatMinorUnits($totalMinorUnits),
        ]);
    }

    private function authorizeUser(Request $request): object
    {
        $user = $request->user();
        abort_unless(
            $user !== null
            && $user->is_active
            && in_array($user->role, ['BUSINESS_OWNER', 'OUTLET_STAFF'], true),
            403,
        );

        return $user;
    }

    private function resolveOutletId(object $user, ?int $requestedOutletId, ?object $booking): ?int
    {
        if ($user->role === 'OUTLET_STAFF') {
            $assignedOutletId = (int) ($user->outlet_id ?? 0);

            abort_if(
                $assignedOutletId < 1
                || ($requestedOutletId !== null && $requestedOutletId !== $assignedOutletId)
                || ($booking !== null && (int) $booking->outlet_id !== $assignedOutletId),
                403,
            );

            $outletId = $assignedOutletId;
        } else {
            $outletId = $requestedOutletId ?? ($booking === null ? null : (int) $booking->outlet_id);

            if ($booking !== null && $outletId !== (int) $booking->outlet_id) {
                abort(404);
            }
        }

        if ($outletId !== null) {
            $this->ensureAuthorizedOutlet($user, $outletId);
        }

        return $outletId;
    }

    private function ensureAuthorizedOutlet(object $user, int $outletId): void
    {
        abort_unless(
            DB::table('outlets')
                ->where('outlet_id', $outletId)
                ->where('is_active', true)
                ->exists(),
            404,
        );

        if ($user->role === 'OUTLET_STAFF' && (int) $user->outlet_id !== $outletId) {
            abort(403);
        }
    }

    private function lockActiveOutlet(object $user, int $outletId): void
    {
        $outlet = DB::table('outlets')
            ->where('outlet_id', $outletId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first(['outlet_id']);

        if ($outlet === null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'This outlet is no longer active.',
            ]);
        }

        if ($user->role === 'OUTLET_STAFF' && (int) $user->outlet_id !== $outletId) {
            abort(403);
        }
    }

    private function findSeatedBooking(?int $bookingId): ?object
    {
        if ($bookingId === null) {
            return null;
        }

        $booking = DB::table('dine_in_bookings')
            ->where('booking_id', $bookingId)
            ->first([
                'booking_id',
                'outlet_id',
                'customer_profile_id',
                'party_name',
                'party_size',
                'status',
                'dining_table_id',
            ]);

        abort_if($booking === null || $booking->status !== 'SEATED', 404);

        return $booking;
    }

    private function validateAvailableTable(int $outletId, int $tableId, int $partySize): void
    {
        $table = DB::table('dining_tables as t')
            ->where('t.dining_table_id', $tableId)
            ->where('t.outlet_id', $outletId)
            ->where('t.is_active', true)
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')
                    ->from('dine_in_bookings as occupied')
                    ->whereColumn('occupied.dining_table_id', 't.dining_table_id')
                    ->where('occupied.status', 'SEATED');
            })
            ->first(['t.seating_capacity']);

        if ($table === null || (int) $table->seating_capacity < $partySize) {
            throw ValidationException::withMessages([
                'dining_table_id' => 'Choose an available table that fits the number of guests.',
            ]);
        }
    }

    private function lookupForView(int $outletId, ?object $booking): ?array
    {
        if ($booking !== null && $booking->customer_profile_id !== null) {
            $profile = DB::table('customer_profiles')
                ->where('customer_profile_id', $booking->customer_profile_id)
                ->first(['customer_profile_id', 'name', 'phone', 'normalized_phone']);

            return $profile === null ? null : [
                'matched' => true,
                'profile_id' => (int) $profile->customer_profile_id,
                'name' => $profile->name,
                'phone' => $profile->phone,
                'normalized_phone' => $profile->normalized_phone,
                'booking_linked' => true,
                'selected' => true,
            ];
        }

        $state = session('walk_in_checkout_lookup');

        if (
            ! is_array($state)
            || (int) ($state['outlet_id'] ?? 0) !== $outletId
            || (int) ($state['booking_id'] ?? 0) !== (int) ($booking->booking_id ?? 0)
            || ! is_string($state['normalized_phone'] ?? null)
        ) {
            return null;
        }

        if (! isset($state['customer_profile_id'])) {
            $matchingProfile = DB::table('customer_profiles')
                ->where('normalized_phone', $state['normalized_phone'])
                ->first(['customer_profile_id']);

            if ($matchingProfile !== null) {
                $state['customer_profile_id'] = (int) $matchingProfile->customer_profile_id;
                session()->put('walk_in_checkout_lookup', $state);
            }
        }

        if (isset($state['customer_profile_id'])) {
            $profile = DB::table('customer_profiles')
                ->where('customer_profile_id', $state['customer_profile_id'])
                ->where('normalized_phone', $state['normalized_phone'])
                ->first(['customer_profile_id', 'name', 'phone', 'normalized_phone']);

            if ($profile !== null) {
                return [
                    'matched' => true,
                    'profile_id' => (int) $profile->customer_profile_id,
                    'name' => $profile->name,
                    'phone' => $profile->phone,
                    'normalized_phone' => $profile->normalized_phone,
                    'booking_linked' => false,
                    'selected' => $state['confirmed'] ?? false,
                ];
            }
        }

        return [
            'matched' => false,
            'profile_id' => null,
            'name' => null,
            'phone' => $state['normalized_phone'],
            'normalized_phone' => $state['normalized_phone'],
            'booking_linked' => false,
            'selected' => false,
        ];
    }

    private function lookupForCheckout(
        int $outletId,
        ?object $booking,
        bool $confirmed,
        string $newCustomerName,
    ): ?array {
        if ($booking !== null && $booking->customer_profile_id !== null) {
            return null;
        }

        $lookup = $this->requireLookupState(
            $outletId,
            $booking === null ? null : (int) $booking->booking_id,
        );
        $profileId = $lookup['customer_profile_id'] ?? null;

        $confirmed = $confirmed || ($lookup['confirmed'] ?? false);
        if ($profileId !== null && ! $confirmed) {
            throw ValidationException::withMessages([
                'confirm_profile' => 'Confirm the matching customer profile before checkout.',
            ]);
        }

        if ($profileId === null && $newCustomerName === '') {
            throw ValidationException::withMessages([
                'new_customer_name' => 'Enter the customer name to create a profile.',
            ]);
        }

        $lookup['confirmed'] = $confirmed;
        $lookup['new_customer_name'] = $newCustomerName;

        return $lookup;
    }

    private function requireLookupState(int $outletId, ?int $bookingId): array
    {
        $lookup = session('walk_in_checkout_lookup');

        if (
            ! is_array($lookup)
            || (int) ($lookup['outlet_id'] ?? 0) !== $outletId
            || (int) ($lookup['booking_id'] ?? 0) !== ($bookingId ?? 0)
            || ! is_string($lookup['normalized_phone'] ?? null)
        ) {
            throw ValidationException::withMessages([
                'phone' => 'Look up the customer phone number before continuing.',
            ]);
        }

        return $lookup;
    }

    private function resolveCustomerProfile(array $lookup, ?int $profileId, string $newName): object
    {
        if ($profileId !== null) {
            if (! ($lookup['confirmed'] ?? true)) {
                throw ValidationException::withMessages([
                    'confirm_profile' => 'Confirm the matching customer profile before continuing.',
                ]);
            }

            $profile = DB::table('customer_profiles')
                ->where('customer_profile_id', $profileId)
                ->where('normalized_phone', $lookup['normalized_phone'])
                ->lockForUpdate()
                ->first(['customer_profile_id', 'name', 'phone']);

            if ($profile === null) {
                throw ValidationException::withMessages([
                    'customer_profile_id' => 'That profile no longer matches the customer lookup. Search again.',
                ]);
            }

            return $profile;
        }

        $existingProfile = DB::table('customer_profiles')
            ->where('normalized_phone', $lookup['normalized_phone'])
            ->lockForUpdate()
            ->first(['customer_profile_id']);

        if ($existingProfile !== null) {
            session()->put('walk_in_checkout_lookup', [
                'outlet_id' => $lookup['outlet_id'],
                'booking_id' => $lookup['booking_id'] ?? null,
                'normalized_phone' => $lookup['normalized_phone'],
                'customer_profile_id' => (int) $existingProfile->customer_profile_id,
            ]);

            throw ValidationException::withMessages([
                'new_customer_name' => 'A profile now exists for this phone number. Review its name before continuing.',
            ]);
        }

        if ($newName === '') {
            throw ValidationException::withMessages([
                'new_customer_name' => 'Enter the customer name to create a profile.',
            ]);
        }

        $profileId = DB::table('customer_profiles')->insertGetId([
            'name' => $newName,
            'phone' => $lookup['normalized_phone'],
            'normalized_phone' => $lookup['normalized_phone'],
            'user_id' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], 'customer_profile_id');

        return (object) [
            'customer_profile_id' => (int) $profileId,
            'name' => $newName,
            'phone' => $lookup['normalized_phone'],
        ];
    }

    private function refreshLookupWithMatchingProfile(array $lookup): void
    {
        $profile = DB::table('customer_profiles')
            ->where('normalized_phone', $lookup['normalized_phone'] ?? '')
            ->first(['customer_profile_id']);

        if ($profile !== null) {
            session()->put('walk_in_checkout_lookup', [
                'outlet_id' => $lookup['outlet_id'],
                'booking_id' => $lookup['booking_id'] ?? null,
                'normalized_phone' => $lookup['normalized_phone'],
                'customer_profile_id' => (int) $profile->customer_profile_id,
            ]);
        }
    }

    private function matchesExistingSale(object $sale, array $review): bool
    {
        if ($sale->order_id !== null) {
            return false;
        }

        $expectedProfileId = $review['customer_profile_id'] ?? null;

        if ($expectedProfileId === null && isset($review['lookup']['normalized_phone'])) {
            $expectedProfileId = DB::table('customer_profiles')
                ->where('normalized_phone', $review['lookup']['normalized_phone'])
                ->value('customer_profile_id');
        }

        if (
            $expectedProfileId === null
            || (int) $sale->customer_profile_id !== (int) $expectedProfileId
        ) {
            return false;
        }

        if ($review['booking_id'] !== null) {
            if ((int) $sale->dine_in_booking_id !== (int) $review['booking_id']) {
                return false;
            }
        } elseif ($review['order_type'] === 'TAKEAWAY') {
            if ($sale->dine_in_booking_id !== null) {
                return false;
            }
        } else {
            $booking = DB::table('dine_in_bookings')
                ->where('booking_id', $sale->dine_in_booking_id)
                ->where('outlet_id', $review['outlet_id'])
                ->where('customer_profile_id', $expectedProfileId)
                ->where('dining_table_id', $review['dining_table_id'])
                ->where('party_size', $review['party_size'])
                ->first(['booking_id']);

            if ($booking === null) {
                return false;
            }
        }

        $existingLines = DB::table('pos_sale_lines')
            ->where('sale_id', $sale->sale_id)
            ->get(['variant_id', 'quantity_sold', 'actual_unit_price'])
            ->map(fn ($line) => [
                (int) $line->variant_id,
                (int) $line->quantity_sold,
                $this->normalizePrice((string) $line->actual_unit_price),
            ])
            ->sort()
            ->values()
            ->all();
        $reviewLines = collect($review['lines'])
            ->map(fn ($line) => [
                (int) $line['variant_id'],
                (int) $line['quantity'],
                $line['actual_unit_price'],
            ])
            ->sort()
            ->values()
            ->all();

        return $existingLines === $reviewLines;
    }

    private function normalizePrice(string $price): string
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');
        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 2, '0');
    }

    private function priceToMinorUnits(string $price): int
    {
        [$whole, $fraction] = array_pad(explode('.', $this->normalizePrice($price), 2), 2, '0');

        return ((int) $whole * 100) + (int) $fraction;
    }

    private function formatMinorUnits(int $minorUnits): string
    {
        return number_format(intdiv($minorUnits, 100), 0, '.', ',').'.'.str_pad((string) ($minorUnits % 100), 2, '0', STR_PAD_LEFT);
    }

    private function formatWeight(string $weight): string
    {
        return str_contains($weight, '.')
            ? rtrim(rtrim($weight, '0'), '.')
            : $weight;
    }
}
