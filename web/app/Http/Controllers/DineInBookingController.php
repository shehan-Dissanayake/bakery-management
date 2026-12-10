<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\DiningTableAvailability;
use App\Support\SriLankanMobilePhone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DineInBookingController extends Controller
{
    public function index(Request $request): RedirectResponse
    {
        $user = $this->authorizeBookingAccess($request);
        $filters = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:65535'],
        ]);
        $outletId = $this->resolveOutletId(
            $user,
            isset($filters['outlet_id']) ? (int) $filters['outlet_id'] : null,
        );
        $lookup = session('dine_in_customer_lookup');
        $openSale = isset($filters['party_size']) || ($outletId !== null && (int) ($lookup['outlet_id'] ?? 0) === $outletId);

        $request->session()->reflash();

        return redirect()->route('walk-in.checkout', [
            'outlet_id' => $outletId,
            'section' => $openSale ? 'sale' : 'tables',
            'party_size' => $filters['party_size'] ?? null,
        ]);
    }

    public function lookupCustomer(Request $request): RedirectResponse
    {
        $user = $this->authorizeBookingAccess($request);
        abort_unless($user->role === 'OUTLET_STAFF', 403);

        $data = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
            'party_size' => ['nullable', 'integer', 'min:1', 'max:65535'],
            'phone' => ['required', 'string', 'max:32'],
        ]);
        $outletId = $this->requiredOutletId(
            $user,
            isset($data['outlet_id']) ? (int) $data['outlet_id'] : null,
        );
        $normalizedPhone = SriLankanMobilePhone::normalize($data['phone']);

        if ($normalizedPhone === null) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a Sri Lankan mobile number in 07XXXXXXXX or +947XXXXXXXX format.',
            ]);
        }

        $profile = DB::table('customer_profiles')
            ->where('normalized_phone', $normalizedPhone)
            ->first(['customer_profile_id']);

        $state = [
            'outlet_id' => $outletId,
            'normalized_phone' => $normalizedPhone,
            'customer_profile_id' => $profile?->customer_profile_id,
        ];
        session()->put('dine_in_customer_lookup', $state);
        session()->put('walk_in_checkout_lookup', $state + ['booking_id' => null]);

        return redirect()
            ->route('dine-in.bookings', array_filter([
                'outlet_id' => $outletId,
                'party_size' => $data['party_size'] ?? null,
            ], static fn ($value) => $value !== null))
            ->with(
                'status',
                $profile === null
                    ? 'No profile matches that number. Create a walk-in profile to continue.'
                    : 'Customer profile found. Confirm the name before continuing.',
            );
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorizeBookingAccess($request);
        $data = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
            'party_name' => ['nullable', 'string', 'max:150'],
            'party_size' => ['required', 'integer', 'min:1', 'max:65535'],
            'mode' => ['required', 'in:seat,wait'],
            'customer_profile_id' => ['nullable', 'integer', 'min:1'],
            'customer_lookup_phone' => ['nullable', 'string', 'max:32'],
            'confirm_profile' => ['sometimes', 'accepted'],
            'new_customer_name' => ['nullable', 'string', 'max:150'],
            'new_customer_phone' => ['nullable', 'string', 'max:32'],
            'dining_table_id' => [
                'nullable',
                'integer',
                'min:1',
                'required_if:mode,seat',
                'prohibited_if:mode,wait',
            ],
        ]);
        $outletId = $this->requiredOutletId(
            $user,
            isset($data['outlet_id']) ? (int) $data['outlet_id'] : null,
        );
        $selectedProfileId = isset($data['customer_profile_id']) ? (int) $data['customer_profile_id'] : null;
        $creatingProfile = isset($data['new_customer_name']) || isset($data['new_customer_phone']);
        $normalizedLookupPhone = null;
        $normalizedNewPhone = null;
        $partyName = trim((string) ($data['party_name'] ?? ''));

        if ($selectedProfileId !== null || $creatingProfile) {
            abort_unless($user->role === 'OUTLET_STAFF', 403);
            $lookupState = session('dine_in_customer_lookup');
            $normalizedLookupPhone = isset($data['customer_lookup_phone'])
                ? SriLankanMobilePhone::normalize($data['customer_lookup_phone'])
                : null;

            if (
                ! is_array($lookupState)
                || (int) ($lookupState['outlet_id'] ?? 0) !== $outletId
                || ! is_string($normalizedLookupPhone)
                || $normalizedLookupPhone !== ($lookupState['normalized_phone'] ?? null)
            ) {
                throw ValidationException::withMessages([
                    'customer_lookup_phone' => 'Look up the customer phone number again before booking.',
                ]);
            }

            if ($selectedProfileId !== null) {
                if (
                    $creatingProfile
                    || ! isset($data['confirm_profile'])
                    || (int) ($lookupState['customer_profile_id'] ?? 0) !== $selectedProfileId
                ) {
                    throw ValidationException::withMessages([
                        'customer_profile_id' => 'Confirm the matching customer profile before booking.',
                    ]);
                }

                $partyName = '';
            } elseif ($creatingProfile) {
                $normalizedNewPhone = isset($data['new_customer_phone'])
                    ? SriLankanMobilePhone::normalize($data['new_customer_phone'])
                    : null;

                if (
                    trim((string) ($data['new_customer_name'] ?? '')) === ''
                    || $normalizedNewPhone === null
                    || $normalizedNewPhone !== $normalizedLookupPhone
                    || ($lookupState['customer_profile_id'] ?? null) !== null
                ) {
                    throw ValidationException::withMessages([
                        'new_customer_phone' => 'Use the phone number that was looked up and enter a customer name.',
                    ]);
                }

                if (isset($data['confirm_profile'])) {
                    throw ValidationException::withMessages([
                        'confirm_profile' => 'A newly created profile does not need existing-profile confirmation.',
                    ]);
                }

                $partyName = trim($data['new_customer_name']);
            }
        } elseif ($partyName === '') {
            throw ValidationException::withMessages([
                'party_name' => 'Enter a customer name.',
            ]);
        }

        try {
            DB::transaction(function () use (
                $data,
                $outletId,
                $partyName,
                $user,
                $selectedProfileId,
                $normalizedLookupPhone,
                $normalizedNewPhone,
            ): void {
                $outlet = DB::table('outlets')
                    ->where('outlet_id', $outletId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first(['outlet_id']);

                if ($outlet === null) {
                    throw ValidationException::withMessages([
                        'outlet_id' => 'Select an active outlet.',
                    ]);
                }

                $tableId = null;
                $status = 'WAITING';
                $seatedAt = null;
                $seatedBy = null;
                $customerProfileId = null;

                if ($selectedProfileId !== null) {
                    $profile = DB::table('customer_profiles')
                        ->where('customer_profile_id', $selectedProfileId)
                        ->where('normalized_phone', $normalizedLookupPhone)
                        ->lockForUpdate()
                        ->first(['customer_profile_id', 'name']);

                    if ($profile === null) {
                        throw ValidationException::withMessages([
                            'customer_profile_id' => 'That profile no longer matches the lookup. Search again.',
                        ]);
                    }

                    $customerProfileId = (int) $profile->customer_profile_id;
                    $bookingPartyName = $profile->name;
                } elseif ($normalizedNewPhone !== null) {
                    try {
                        $customerProfileId = DB::table('customer_profiles')->insertGetId([
                            'name' => $partyName,
                            'phone' => $normalizedNewPhone,
                            'normalized_phone' => $normalizedNewPhone,
                            'user_id' => null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ], 'customer_profile_id');
                        $bookingPartyName = $partyName;
                    } catch (UniqueConstraintViolationException $exception) {
                        $matchingProfile = DB::table('customer_profiles')
                            ->where('normalized_phone', $normalizedNewPhone)
                            ->lockForUpdate()
                            ->first(['customer_profile_id']);

                        if ($matchingProfile === null) {
                            throw $exception;
                        }

                        $state = [
                            'outlet_id' => $outletId,
                            'normalized_phone' => $normalizedNewPhone,
                            'customer_profile_id' => $matchingProfile->customer_profile_id,
                        ];
                        session()->put('dine_in_customer_lookup', $state);
                        session()->put('walk_in_checkout_lookup', $state + ['booking_id' => null]);

                        throw ValidationException::withMessages([
                            'new_customer_phone' => 'A profile was just created for this number. Review its matching name before booking.',
                        ]);
                    }
                } else {
                    $bookingPartyName = $partyName;
                }

                if ($data['mode'] === 'seat') {
                    $table = $this->lockAvailableTable(
                        $outletId,
                        (int) $data['dining_table_id'],
                        (int) $data['party_size'],
                    );
                    $tableId = (int) $table->dining_table_id;
                    $status = 'SEATED';
                    $seatedAt = now();
                    $seatedBy = $user->user_id;
                }

                DB::table('dine_in_bookings')->insert([
                    'outlet_id' => $outletId,
                    'dining_table_id' => $tableId,
                    'customer_profile_id' => $customerProfileId,
                    'party_name' => $bookingPartyName,
                    'party_size' => (int) $data['party_size'],
                    'status' => $status,
                    'created_by' => $user->user_id,
                    'seated_by' => $seatedBy,
                    'completed_by' => null,
                    'cancelled_by' => null,
                    'seated_at' => $seatedAt,
                    'completed_at' => null,
                    'cancelled_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            if (
                $normalizedNewPhone !== null
                && DB::table('customer_profiles')->where('normalized_phone', $normalizedNewPhone)->exists()
            ) {
                throw ValidationException::withMessages([
                    'new_customer_phone' => 'A profile was just created for this number. Look it up again and confirm the matching name.',
                ]);
            }

            throw $exception;
        }

        if ($selectedProfileId !== null || $normalizedNewPhone !== null) {
            session()->forget(['dine_in_customer_lookup', 'walk_in_checkout_lookup']);
        }

        return redirect()
            ->route('dine-in.bookings', ['outlet_id' => $outletId])
            ->with('status', $data['mode'] === 'seat' ? 'Walk-in customer seated.' : 'Customer added to the waiting list.');
    }

    public function seatWaiting(Request $request, int $booking_id): RedirectResponse
    {
        $user = $this->authorizeBookingAccess($request);
        $data = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
            'dining_table_id' => ['required', 'integer', 'min:1'],
        ]);
        $requestedOutletId = isset($data['outlet_id']) ? (int) $data['outlet_id'] : null;

        DB::transaction(function () use ($booking_id, $data, $requestedOutletId, $user): void {
            $bookingSnapshot = DB::table('dine_in_bookings')
                ->where('booking_id', $booking_id)
                ->first(['booking_id', 'outlet_id', 'party_size', 'status']);

            abort_if($bookingSnapshot === null, 404);
            $outletId = $this->requiredOutletId($user, $requestedOutletId);
            $this->ensureBookingOutlet($bookingSnapshot, $outletId);

            if ($bookingSnapshot->status !== 'WAITING') {
                throw ValidationException::withMessages([
                    'booking' => 'Only a waiting customer can be seated.',
                ]);
            }

            $table = $this->lockAvailableTable(
                $outletId,
                (int) $data['dining_table_id'],
                (int) $bookingSnapshot->party_size,
            );

            $booking = DB::table('dine_in_bookings')
                ->where('booking_id', $booking_id)
                ->lockForUpdate()
                ->first(['booking_id', 'outlet_id', 'party_size', 'status']);

            abort_if($booking === null, 404);
            $this->ensureBookingOutlet($booking, $outletId);

            if ($booking->status !== 'WAITING') {
                throw ValidationException::withMessages([
                    'booking' => 'Only a waiting customer can be seated.',
                ]);
            }

            if ((int) $booking->party_size > (int) $table->seating_capacity) {
                throw ValidationException::withMessages([
                    'dining_table_id' => 'This table does not have enough seats for the number of guests.',
                ]);
            }

            DB::table('dine_in_bookings')
                ->where('booking_id', $booking->booking_id)
                ->update([
                    'dining_table_id' => $table->dining_table_id,
                    'status' => 'SEATED',
                    'seated_by' => $user->user_id,
                    'seated_at' => now(),
                    'updated_at' => now(),
                ]);
        }, 3);

        return redirect()
            ->to($this->workspaceDestination($request, $requestedOutletId ?? $user->outlet_id, 'tables'))
            ->with('status', 'Waiting customer seated.');
    }

    public function cancelWaiting(Request $request, int $booking_id): RedirectResponse
    {
        $user = $this->authorizeBookingAccess($request);
        $data = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $requestedOutletId = isset($data['outlet_id']) ? (int) $data['outlet_id'] : null;

        DB::transaction(function () use ($booking_id, $requestedOutletId, $user): void {
            $booking = DB::table('dine_in_bookings')
                ->where('booking_id', $booking_id)
                ->lockForUpdate()
                ->first(['booking_id', 'outlet_id', 'status']);

            abort_if($booking === null, 404);
            $outletId = $this->requiredOutletId($user, $requestedOutletId);
            $this->ensureBookingOutlet($booking, $outletId);

            if ($booking->status !== 'WAITING') {
                throw ValidationException::withMessages([
                    'booking' => 'Only a waiting customer can be cancelled.',
                ]);
            }

            DB::table('dine_in_bookings')
                ->where('booking_id', $booking->booking_id)
                ->update([
                    'status' => 'CANCELLED',
                    'cancelled_by' => $user->user_id,
                    'cancelled_at' => now(),
                    'updated_at' => now(),
                ]);
        }, 3);

        return redirect()
            ->to($this->workspaceDestination($request, $requestedOutletId ?? $user->outlet_id, 'waiting'))
            ->with('status', 'Waiting customer cancelled.');
    }

    public function completeVisit(Request $request, int $booking_id): RedirectResponse
    {
        $user = $this->authorizeBookingAccess($request);
        $data = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $requestedOutletId = isset($data['outlet_id']) ? (int) $data['outlet_id'] : null;

        DB::transaction(function () use ($booking_id, $requestedOutletId, $user): void {
            $bookingSnapshot = DB::table('dine_in_bookings')
                ->where('booking_id', $booking_id)
                ->first(['booking_id', 'outlet_id', 'dining_table_id', 'status']);

            abort_if($bookingSnapshot === null, 404);
            $outletId = $this->requiredOutletId($user, $requestedOutletId);
            $this->ensureBookingOutlet($bookingSnapshot, $outletId);

            if ($bookingSnapshot->status !== 'SEATED' || $bookingSnapshot->dining_table_id === null) {
                throw ValidationException::withMessages([
                    'booking' => 'Only a seated customer visit can be completed.',
                ]);
            }

            $table = DB::table('dining_tables')
                ->where('dining_table_id', $bookingSnapshot->dining_table_id)
                ->where('outlet_id', $outletId)
                ->lockForUpdate()
                ->first(['dining_table_id']);

            abort_if($table === null, 404);

            $booking = DB::table('dine_in_bookings')
                ->where('booking_id', $booking_id)
                ->lockForUpdate()
                ->first(['booking_id', 'outlet_id', 'dining_table_id', 'status']);

            abort_if($booking === null, 404);
            $this->ensureBookingOutlet($booking, $outletId);

            if (
                $booking->status !== 'SEATED'
                || (int) $booking->dining_table_id !== (int) $table->dining_table_id
            ) {
                throw ValidationException::withMessages([
                    'booking' => 'Only the current seated visit can release this table.',
                ]);
            }

            DB::table('dine_in_bookings')
                ->where('booking_id', $booking->booking_id)
                ->update([
                    'status' => 'COMPLETED',
                    'completed_by' => $user->user_id,
                    'completed_at' => now(),
                    'updated_at' => now(),
                ]);
        }, 3);

        return redirect()
            ->to($this->workspaceDestination($request, $requestedOutletId ?? $user->outlet_id, 'tables'))
            ->with('status', 'Visit completed and table released.');
    }

    private function workspaceDestination(Request $request, ?int $outletId, string $section): string
    {
        return $request->boolean('workspace')
            ? route('walk-in.checkout', ['outlet_id' => $outletId, 'section' => $section])
            : route('dine-in.bookings', ['outlet_id' => $outletId]);
    }

    private function authorizeBookingAccess(Request $request): User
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

    private function resolveOutletId(User $user, ?int $requestedOutletId): ?int
    {
        if ($user->role === 'BUSINESS_OWNER') {
            if ($requestedOutletId === null) {
                return null;
            }

            if (! DB::table('outlets')->where('outlet_id', $requestedOutletId)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'Select an active outlet.',
                ]);
            }

            return $requestedOutletId;
        }

        if ($user->outlet_id === null) {
            abort(403);
        }

        $assignedOutletId = (int) $user->outlet_id;
        if ($requestedOutletId !== null && $requestedOutletId !== $assignedOutletId) {
            abort(403);
        }

        abort_unless(
            DB::table('outlets')->where('outlet_id', $assignedOutletId)->where('is_active', true)->exists(),
            403,
        );

        return $assignedOutletId;
    }

    private function requiredOutletId(User $user, ?int $requestedOutletId): int
    {
        $outletId = $this->resolveOutletId($user, $requestedOutletId);

        if ($outletId === null) {
            throw ValidationException::withMessages([
                'outlet_id' => 'Select an active outlet.',
            ]);
        }

        return $outletId;
    }

    private function ensureBookingOutlet(object $booking, int $outletId): void
    {
        if ((int) $booking->outlet_id !== $outletId) {
            abort(403);
        }
    }

    private function lockAvailableTable(int $outletId, int $tableId, int $partySize): object
    {
        return app(DiningTableAvailability::class)->lockAvailableTable($outletId, $tableId, $partySize);
    }
}
