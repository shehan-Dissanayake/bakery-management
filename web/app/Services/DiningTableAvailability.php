<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiningTableAvailability
{
    public function tablesAt(int $outletId): Collection
    {
        return DB::table('dining_tables as t')
            ->leftJoin('dine_in_bookings as b', fn ($join) => $join
                ->on('b.dining_table_id', '=', 't.dining_table_id')->where('b.status', 'SEATED'))
            ->where('t.outlet_id', $outletId)
            ->orderBy('t.table_label')->orderBy('t.dining_table_id')
            ->get([
                't.dining_table_id', 't.table_label', 't.seating_capacity', 't.is_active',
                'b.booking_id as current_booking_id', 'b.party_name as current_party_name',
                'b.party_size as current_party_size', 'b.seated_at as current_seated_at',
            ]);
    }

    public function availableAt(int $outletId): Collection
    {
        return $this->tablesAt($outletId)->where('is_active', true)
            ->whereNull('current_booking_id')->sortBy('seating_capacity')->values();
    }

    public function waitingAt(int $outletId): Collection
    {
        return DB::table('dine_in_bookings')->where('outlet_id', $outletId)->where('status', 'WAITING')
            ->orderBy('created_at')->orderBy('booking_id')
            ->get(['booking_id', 'party_name', 'party_size', 'created_at']);
    }

    public function lockAvailableTable(int $outletId, int $tableId, int $partySize): object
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
                'dining_table_id' => 'This table does not have enough seats for the customer group.',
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

    public function lockSeatedBooking(int $outletId, int $bookingId): object
    {
        $booking = DB::table('dine_in_bookings')
            ->where('booking_id', $bookingId)
            ->where('outlet_id', $outletId)
            ->where('status', 'SEATED')
            ->lockForUpdate()
            ->first([
                'booking_id',
                'dining_table_id',
                'customer_profile_id',
                'party_name',
                'party_size',
            ]);

        if ($booking === null) {
            throw ValidationException::withMessages([
                'booking_id' => 'This dine-in visit is no longer open.',
            ]);
        }

        return $booking;
    }
}
