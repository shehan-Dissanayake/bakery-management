<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PurchaseReceiving
{
    public function receive(
        object $purchaseLine,
        ?int $requestedOutletId,
        string $expiryDate,
        int $ownerId,
    ): int {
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
        return $batchId;
    }

}
