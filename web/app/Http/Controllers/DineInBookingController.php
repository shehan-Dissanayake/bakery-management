<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class DineInBookingController extends Controller
{
    public function index(Request $request): View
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
        $outlets = $this->authorizedOutlets($user);
        $partySize = isset($filters['party_size']) ? (int) $filters['party_size'] : null;
        $tables = collect();
        $freeTables = collect();
        $availableTables = collect();
        $waitingBookings = collect();

        if ($outletId !== null) {
            $tables = DB::table('dining_tables as t')
                ->leftJoin('dine_in_bookings as b', function ($join): void {
                    $join->on('b.dining_table_id', '=', 't.dining_table_id')
                        ->where('b.status', 'SEATED');
                })
                ->where('t.outlet_id', $outletId)
                ->where('t.is_active', true)
                ->orderBy('t.table_label')
                ->orderBy('t.dining_table_id')
                ->get([
                    't.dining_table_id',
                    't.table_label',
                    't.seating_capacity',
                    'b.booking_id as current_booking_id',
                    'b.party_name as current_party_name',
                    'b.party_size as current_party_size',
                    'b.seated_at as current_seated_at',
                ]);

            $freeTables = DB::table('dining_tables as t')
                ->where('t.outlet_id', $outletId)
                ->where('t.is_active', true)
                ->whereNotExists(function ($query): void {
                    $query->selectRaw('1')
                        ->from('dine_in_bookings as occupied')
                        ->whereColumn('occupied.dining_table_id', 't.dining_table_id')
                        ->where('occupied.status', 'SEATED');
                })
                ->orderBy('t.seating_capacity')
                ->orderBy('t.table_label')
                ->orderBy('t.dining_table_id')
                ->get([
                    't.dining_table_id',
                    't.table_label',
                    't.seating_capacity',
                ]);
            if ($partySize !== null) {
                $availableTables = $freeTables
                    ->where('seating_capacity', '>=', $partySize)
                    ->values();
            }

            $waitingBookings = DB::table('dine_in_bookings')
                ->where('outlet_id', $outletId)
                ->where('status', 'WAITING')
                ->orderBy('created_at')
                ->orderBy('booking_id')
                ->get([
                    'booking_id',
                    'party_name',
                    'party_size',
                    'created_at',
                ]);
        }

        return view('dine-in.bookings', [
            'isOwner' => $user->role === 'BUSINESS_OWNER',
            'outlets' => $outlets,
            'selectedOutletId' => $outletId,
            'partySize' => $partySize,
            'tables' => $tables,
            'freeTables' => $freeTables,
            'availableTables' => $availableTables,
            'waitingBookings' => $waitingBookings,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->authorizeBookingAccess($request);
        $data = $request->validate([
            'outlet_id' => ['nullable', 'integer', 'min:1'],
            'party_name' => ['required', 'string', 'max:150'],
            'party_size' => ['required', 'integer', 'min:1', 'max:65535'],
            'mode' => ['required', 'in:seat,wait'],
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
        $partyName = trim($data['party_name']);

        DB::transaction(function () use ($data, $outletId, $partyName, $user): void {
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
                'party_name' => $partyName,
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

        return redirect()
            ->route('dine-in.bookings', ['outlet_id' => $outletId])
            ->with('status', $data['mode'] === 'seat' ? 'Walk-in party seated.' : 'Party added to the waiting list.');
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
                    'booking' => 'Only a waiting party can be seated.',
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
                    'booking' => 'Only a waiting party can be seated.',
                ]);
            }

            if ((int) $booking->party_size > (int) $table->seating_capacity) {
                throw ValidationException::withMessages([
                    'dining_table_id' => 'This table does not have enough seats for the party.',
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
            ->route('dine-in.bookings', ['outlet_id' => $requestedOutletId ?? $user->outlet_id])
            ->with('status', 'Waiting party seated.');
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
                    'booking' => 'Only a waiting party can be cancelled.',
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
            ->route('dine-in.bookings', ['outlet_id' => $requestedOutletId ?? $user->outlet_id])
            ->with('status', 'Waiting party cancelled.');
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
                    'booking' => 'Only a seated party can complete a visit.',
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
            ->route('dine-in.bookings', ['outlet_id' => $requestedOutletId ?? $user->outlet_id])
            ->with('status', 'Visit completed and table released.');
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

    private function authorizedOutlets(User $user): Collection
    {
        $query = DB::table('outlets')
            ->where('is_active', true)
            ->orderBy('outlet_name')
            ->orderBy('outlet_id');

        if ($user->role === 'OUTLET_STAFF') {
            $query->where('outlet_id', $user->outlet_id);
        }

        return $query->get(['outlet_id', 'outlet_name']);
    }

    private function ensureBookingOutlet(object $booking, int $outletId): void
    {
        if ((int) $booking->outlet_id !== $outletId) {
            abort(403);
        }
    }

    private function lockAvailableTable(int $outletId, int $tableId, int $partySize): object
    {
        $table = DB::table('dining_tables')
            ->where('dining_table_id', $tableId)
            ->where('outlet_id', $outletId)
            ->where('is_active', true)
            ->lockForUpdate()
            ->first(['dining_table_id', 'seating_capacity']);

        if ($table === null) {
            throw ValidationException::withMessages([
                'dining_table_id' => 'Select an active table at this outlet.',
            ]);
        }

        if ((int) $table->seating_capacity < $partySize) {
            throw ValidationException::withMessages([
                'dining_table_id' => 'This table does not have enough seats for the party.',
            ]);
        }

        if (
            DB::table('dine_in_bookings')
                ->where('dining_table_id', $tableId)
                ->where('status', 'SEATED')
                ->lockForUpdate()
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'dining_table_id' => 'This table is already occupied.',
            ]);
        }

        return $table;
    }
}
