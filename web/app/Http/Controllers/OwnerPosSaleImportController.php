<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class OwnerPosSaleImportController extends Controller
{
    public function create(Request $request): View
    {
        $this->authorizeLocalOwner($request);

        $outlets = DB::table('outlets')
            ->where('is_active', true)
            ->orderBy('outlet_name')
            ->get(['outlet_id', 'outlet_name']);

        return view('owner.pos-sale-import', ['outlets' => $outlets]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeLocalOwner($request);

        $data = $request->validate([
            'outlet_id' => ['required', 'integer', 'min:1'],
            'pos_transaction_ref' => ['required', 'string', 'max:128'],
            'sold_at' => ['required', 'date_format:Y-m-d\TH:i'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.pos_item_code' => ['required', 'string', 'max:100'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:4294967295'],
            'lines.*.actual_unit_price' => ['required', 'regex:/\A[0-9]{1,10}(?:\.[0-9]{1,2})?\z/'],
        ]);

        $outletId = (int) $data['outlet_id'];
        $transactionReference = trim($data['pos_transaction_ref']);
        $soldAt = str_replace('T', ' ', $data['sold_at']).':00';
        $lines = [];

        foreach (array_values($data['lines']) as $line) {
            $lines[] = [
                'pos_item_code' => trim($line['pos_item_code']),
                'quantity' => (int) $line['quantity'],
                'actual_unit_price' => $this->normalizePrice($line['actual_unit_price']),
            ];
        }

        $canonicalLines = $lines;
        usort($canonicalLines, function ($left, $right) {
            return [
                $left['pos_item_code'],
                $left['quantity'],
                $left['actual_unit_price'],
            ] <=> [
                $right['pos_item_code'],
                $right['quantity'],
                $right['actual_unit_price'],
            ];
        });

        $payload = [
            'outlet_id' => $outletId,
            'pos_transaction_ref' => $transactionReference,
            'sold_at' => $soldAt,
            'lines' => $canonicalLines,
        ];
        $payloadJson = $this->canonicalJson($payload);

        $result = DB::transaction(function () use ($outletId, $transactionReference, $soldAt, $lines, $payloadJson): string {
            $outlet = DB::table('outlets')
                ->where('outlet_id', $outletId)
                ->lockForUpdate()
                ->first(['outlet_id', 'is_active']);

            abort_if($outlet === null, 404);

            $existingSale = DB::table('pos_sales')
                ->where('outlet_id', $outletId)
                ->where('pos_transaction_ref', $transactionReference)
                ->lockForUpdate()
                ->first(['sale_id']);

            if ($existingSale !== null) {
                $existingImport = DB::table('pos_sale_imports')
                    ->where('outlet_id', $outletId)
                    ->where('pos_transaction_ref', $transactionReference)
                    ->where('sale_id', $existingSale->sale_id)
                    ->where('processing_status', 'PROCESSED')
                    ->orderByDesc('import_id')
                    ->lockForUpdate()
                    ->first(['payload']);

                if (
                    $existingImport !== null
                    && $this->canonicalJson(json_decode($existingImport->payload, true, 512, JSON_THROW_ON_ERROR)) === $payloadJson
                ) {
                    return 'duplicate';
                }

                throw ValidationException::withMessages([
                    'pos_transaction_ref' => 'This outlet transaction reference was already used for a different sale.',
                ]);
            }

            if (! $outlet->is_active) {
                throw ValidationException::withMessages([
                    'outlet_id' => 'Select an active outlet.',
                ]);
            }

            $posItemCodes = collect($lines)->pluck('pos_item_code')->unique()->values();
            $mappings = DB::table('pos_item_mappings')
                ->where('outlet_id', $outletId)
                ->whereIn('pos_item_code', $posItemCodes)
                ->orderBy('pos_item_code')
                ->lockForUpdate()
                ->get(['pos_item_code', 'variant_id'])
                ->keyBy('pos_item_code');

            foreach ($lines as $index => $line) {
                $mapping = $mappings->get($line['pos_item_code']);

                if ($mapping === null) {
                    throw ValidationException::withMessages([
                        "lines.$index.pos_item_code" => 'This POS item code is not mapped at the selected outlet.',
                    ]);
                }

                $lines[$index]['variant_id'] = (int) $mapping->variant_id;
            }

            $variantIds = collect($lines)->pluck('variant_id')->unique()->values();
            $batches = DB::table('stock_batches as b')
                ->join('purchase_lines as pl', 'pl.purchase_line_id', '=', 'b.purchase_line_id')
                ->join('supplier_offers as so', 'so.offer_id', '=', 'pl.offer_id')
                ->join('purchases as pu', 'pu.purchase_id', '=', 'pl.purchase_id')
                ->whereIn('so.variant_id', $variantIds)
                ->where('pu.receiving_outlet_id', $outletId)
                ->where('b.expiry_date', '>=', today()->toDateString())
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
                    ->map(fn ($reservations) => (int) $reservations->sum('quantity_reserved'));
            }

            $batchesByVariant = $batches
                ->groupBy('variant_id')
                ->map(function ($variantBatches) use ($reservedQuantitiesByBatch) {
                    return $variantBatches
                        ->map(function ($batch) use ($reservedQuantitiesByBatch) {
                            $batch->available_quantity = max(
                                0,
                                (int) $batch->quantity_remaining
                                    - (int) $reservedQuantitiesByBatch->get($batch->batch_id, 0),
                            );

                            return $batch;
                        })
                        ->sort(function ($left, $right) {
                            $expiryOrder = strcmp((string) $left->expiry_date, (string) $right->expiry_date);

                            return $expiryOrder !== 0
                                ? $expiryOrder
                                : ((int) $left->batch_id <=> (int) $right->batch_id);
                        })
                        ->values();
                });
            $remainingByBatch = [];

            foreach ($batches as $batch) {
                $remainingByBatch[(int) $batch->batch_id] = (int) $batch->available_quantity;
            }

            $allocations = [];

            foreach ($lines as $index => $line) {
                $quantityNeeded = $line['quantity'];
                $variantBatches = $batchesByVariant->get($line['variant_id'], collect());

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
                'order_id' => null,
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
                        'lines' => 'Stock changed while the sale was being imported. No sale was saved.',
                    ]);
                }

                DB::table('stock_movements')->insert([
                    'batch_id' => $allocation['batch_id'],
                    'movement_type' => 'SALE',
                    'quantity_change' => -$quantity,
                    'occurred_at' => $soldAt,
                    'performed_by' => null,
                    'sale_line_id' => $saleLineIds[$allocation['line_index']],
                    'reason' => 'Local POS import '.$transactionReference,
                    'reservation_id' => null,
                ]);
            }

            DB::table('pos_sale_imports')->insert([
                'outlet_id' => $outletId,
                'pos_transaction_ref' => $transactionReference,
                'payload' => $payloadJson,
                'processing_status' => 'PROCESSED',
                'review_reason' => null,
                'sale_id' => $saleId,
                'received_at' => now(),
            ]);

            return 'processed';
        }, 3);

        $oldInput = [
            'outlet_id' => $outletId,
            'pos_transaction_ref' => $transactionReference,
            'sold_at' => str_replace(' ', 'T', substr($soldAt, 0, 16)),
            'lines' => array_map(function ($line) {
                return [
                    'pos_item_code' => $line['pos_item_code'],
                    'quantity' => $line['quantity'],
                    'actual_unit_price' => $line['actual_unit_price'],
                ];
            }, $lines),
        ];

        return redirect()
            ->route('owner.pos-sales-import.create')
            ->withInput($oldInput)
            ->with('status', $result === 'duplicate'
                ? 'This POS sale was already processed.'
                : 'POS sale imported successfully.');
    }

    private function authorizeLocalOwner(Request $request): void
    {
        abort_unless(app()->environment('local', 'testing'), 404);

        $owner = $request->user();
        abort_unless($owner !== null && $owner->role === 'BUSINESS_OWNER' && $owner->is_active, 403);
    }

    private function normalizePrice(string $price): string
    {
        [$whole, $fraction] = array_pad(explode('.', $price, 2), 2, '');
        $whole = ltrim($whole, '0');

        return ($whole === '' ? '0' : $whole).'.'.str_pad($fraction, 2, '0');
    }

    private function canonicalJson(mixed $value): string
    {
        $sortKeys = function ($item) use (&$sortKeys) {
            if (! is_array($item)) {
                return $item;
            }

            if (! array_is_list($item)) {
                ksort($item, SORT_STRING);
            }

            foreach ($item as $key => $nested) {
                $item[$key] = $sortKeys($nested);
            }

            return $item;
        };

        return json_encode($sortKeys($value), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }
}
