<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DiningTableAvailability
{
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
