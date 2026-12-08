<?php

namespace App\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PosSaleRecorder
{
    /**
     * @param  array<int, array{variant_id: int, quantity: int, actual_unit_price: string}>  $lines
     */
    public function record(
        int $outletId,
        string $transactionReference,
        string $soldAt,
        array $lines,
        ?int $orderId = null,
        ?int $customerProfileId = null,
        ?int $dineInBookingId = null,
        string $reasonPrefix = 'Local POS import',
    ): int {
        $variantIds = collect($lines)->pluck('variant_id')->unique()->values();
        $batches = DB::table('stock_batches as b')
            ->join('purchase_lines as pl', 'pl.purchase_line_id', '=', 'b.purchase_line_id')
            ->join('supplier_offers as so', 'so.offer_id', '=', 'pl.offer_id')
            ->join('purchases as pu', 'pu.purchase_id', '=', 'pl.purchase_id')
            ->whereIn('so.variant_id', $variantIds)
            ->where('pu.receiving_outlet_id', $outletId)
            ->where('b.expiry_date', '>=', today()->toDateString())
            ->orderBy('b.expiry_date')
            ->orderBy('b.batch_id')
            ->lockForUpdate()
            ->get([
                'b.batch_id',
                'b.quantity_remaining',
                'b.expiry_date',
                'so.variant_id',
            ]);

        $reservedQuantitiesByBatch = collect();

        if ($batches->isNotEmpty()) {
            $reservedQuantitiesByBatch = DB::table('stock_reservations')
                ->whereIn('batch_id', $batches->pluck('batch_id'))
                ->where('status', 'ACTIVE')
                ->orderBy('reservation_id')
                ->lockForUpdate()
                ->get(['batch_id', 'quantity_reserved'])
                ->groupBy('batch_id')
                ->map(fn (Collection $reservations) => (int) $reservations->sum('quantity_reserved'));
        }

        $batchesByVariant = $batches
            ->groupBy('variant_id')
            ->map(function (Collection $variantBatches) use ($reservedQuantitiesByBatch) {
                return $variantBatches
                    ->map(function ($batch) use ($reservedQuantitiesByBatch) {
                        $batch->available_quantity = max(
                            0,
                            (int) $batch->quantity_remaining
                                - (int) $reservedQuantitiesByBatch->get($batch->batch_id, 0),
                        );

                        return $batch;
                    })
                    ->values();
            });
        $remainingByBatch = [];

        foreach ($batches as $batch) {
            $remainingByBatch[(int) $batch->batch_id] = (int) $batch->available_quantity;
        }

        $allocations = [];

        foreach ($lines as $index => $line) {
            $quantityNeeded = (int) $line['quantity'];
            $variantBatches = $batchesByVariant->get((int) $line['variant_id'], collect());

            foreach ($variantBatches as $batch) {
                $batchId = (int) $batch->batch_id;
                $quantityToDeduct = min($quantityNeeded, $remainingByBatch[$batchId]);

                if ($quantityToDeduct === 0) {
                    continue;
                }

                $allocations[] = [
                    'line_index' => $index,
                    'batch_id' => $batchId,
                    'quantity' => $quantityToDeduct,
                ];
                $remainingByBatch[$batchId] -= $quantityToDeduct;
                $quantityNeeded -= $quantityToDeduct;

                if ($quantityNeeded === 0) {
                    break;
                }
            }

            if ($quantityNeeded > 0) {
                throw ValidationException::withMessages([
                    "lines.$index.quantity" => 'There is not enough unreserved, unexpired stock at this outlet.',
                ]);
            }
        }

        $saleId = DB::table('pos_sales')->insertGetId([
            'outlet_id' => $outletId,
            'pos_transaction_ref' => $transactionReference,
            'sold_at' => $soldAt,
            'order_id' => $orderId,
            'customer_profile_id' => $customerProfileId,
            'dine_in_booking_id' => $dineInBookingId,
        ], 'sale_id');
        $saleLineIds = [];

        foreach ($lines as $index => $line) {
            $saleLineIds[$index] = DB::table('pos_sale_lines')->insertGetId([
                'sale_id' => $saleId,
                'variant_id' => $line['variant_id'],
                'quantity_sold' => $line['quantity'],
                'actual_unit_price' => $line['actual_unit_price'],
            ], 'sale_line_id');
        }

        foreach ($allocations as $allocation) {
            $quantity = $allocation['quantity'];
            $batchUpdated = DB::table('stock_batches')
                ->where('batch_id', $allocation['batch_id'])
                ->where('quantity_remaining', '>=', $quantity)
                ->decrement('quantity_remaining', $quantity);

            if ($batchUpdated !== 1) {
                throw ValidationException::withMessages([
                    'lines' => 'Stock changed while recording the sale. No sale was saved.',
                ]);
            }

            DB::table('stock_movements')->insert([
                'batch_id' => $allocation['batch_id'],
                'movement_type' => 'SALE',
                'quantity_change' => -$quantity,
                'occurred_at' => $soldAt,
                'performed_by' => null,
                'sale_line_id' => $saleLineIds[$allocation['line_index']],
                'reason' => $reasonPrefix.' '.$transactionReference,
                'reservation_id' => null,
            ]);
        }

        return (int) $saleId;
    }
}
