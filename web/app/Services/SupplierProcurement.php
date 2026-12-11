<?php

namespace App\Services;

use App\Support\OnlineOrderType;
use App\Support\PriceAmount;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierProcurement
{
    public static function today(): string
    {
        return now('Asia/Colombo')->toDateString();
    }

    public static function require(bool $condition, string $message): void
    {
        if (! $condition) {
            throw ValidationException::withMessages(['allocation' => $message]);
        }
    }

    public function order(string $reference): object
    {
        $order = DB::table('customer_orders')->where('order_reference', $reference)->lockForUpdate()->first();
        abort_if($order === null, 404);
        self::require(! OnlineOrderType::usesOutletStock($order), 'Supplier plans are for Bulk and Event orders.');
        return $order;
    }

    public function open(object $order): void
    {
        self::require(in_array($order->status, ['SUBMITTED', 'SOURCING'], true), 'This order is closed for procurement changes.');
    }

    public function outlet(int $id): void
    {
        self::require(DB::table('outlets')->where('outlet_id', $id)->where('is_active', true)->lockForUpdate()->first() !== null, 'Select an active fulfilling outlet.');
    }

    public function lines(object $order): Builder
    {
        return DB::table('customer_order_lines')->where('order_id', $order->order_id);
    }

    public function allocations(object $order): Builder
    {
        return DB::table('supplier_allocations')->whereIn('supplier_allocations.order_line_id', $this->lines($order)->select('order_line_id'));
    }

    public function offers(): Builder
    {
        return DB::table('supplier_offers as offer')
            ->join('suppliers as supplier', 'supplier.supplier_id', '=', 'offer.supplier_id')
            ->where('offer.is_active', true)->where('supplier.is_active', true);
    }

    public function cost(string $decimal): int
    {
        return PriceAmount::minor($decimal);
    }

    public function agreedMinor(object $allocation): int
    {
        if (isset($allocation->agreed_unit_cost)) {
            return PriceAmount::minor((string) $allocation->agreed_unit_cost);
        }

        return ($allocation->pricing_method ?? 'REGULAR') === 'NEGOTIATED'
            ? PriceAmount::minor((string) $allocation->negotiated_unit_cost)
            : (int) $allocation->reviewed_cost_minor;
    }

    public function offer(int $offerId, int $variantId, int $reviewed): object
    {
        $offer = $this->offers()->where('offer.offer_id', $offerId)->where('offer.variant_id', $variantId)
            ->lockForUpdate()->first(['offer.*']);
        self::require($offer !== null, 'This supplier offer is no longer eligible. Select an active offer for this variant.');
        self::require($this->cost((string) $offer->unit_cost) === $reviewed, 'A supplier price changed. Review the latest price and save the allocation before confirming.');
        return $offer;
    }

    public function deadline(object $order, string $date): void
    {
        self::require($order->requested_fulfilment_date !== null && $date >= self::today()
            && $date <= $order->requested_fulfilment_date, 'The supplier deadline must be today or later and no later than the customer requested date.');
    }

    public function commit(object $order, object $allocation, object $offer, int $owner): void
    {
        $purchase = DB::table('purchases')->insertGetId([
            'supplier_id' => $offer->supplier_id, 'receiving_outlet_id' => $order->fulfilling_outlet_id,
            'recorded_by' => $owner, 'purchased_at' => now(),
        ], 'purchase_id');
        $line = DB::table('purchase_lines')->insertGetId([
            'purchase_id' => $purchase, 'offer_id' => $offer->offer_id,
            'order_line_id' => $allocation->order_line_id, 'quantity_ordered' => $allocation->quantity,
            'agreed_unit_cost' => PriceAmount::decimal($this->agreedMinor($allocation)),
        ], 'purchase_line_id');
        DB::table('supplier_allocations')->where('id', $allocation->id)->update([
            'purchase_line_id' => $line, 'status' => 'ASSIGNED', 'confirmed_at' => now(),
            'changed_by' => $owner, 'updated_at' => now(),
        ]);
    }

    public function exact(Collection $lines, Collection $allocations): void
    {
        self::require($lines->isNotEmpty(), 'This order has no items.');
        foreach ($lines as $line) {
            self::require((int) $allocations->where('order_line_id', $line->order_line_id)->sum('quantity') === (int) $line->quantity_ordered,
                'Allocate exactly the required quantity for every order item.');
        }
    }

    public function ready(object $order, Collection $lines): void
    {
        $allocations = $this->allocations($order)->where('status', '!=', 'CANCELLED')->orderBy('id')->lockForUpdate()->get();
        $this->exact($lines, $allocations);
        foreach ($allocations as $allocation) {
            self::require($allocation->status === 'RECEIVED', 'All supplier allocations must be received before confirming or fulfilling this order.');
        }
        $purchases = DB::table('purchase_lines as line')
            ->join('purchases as purchase', 'purchase.purchase_id', '=', 'line.purchase_id')
            ->join('supplier_offers as offer', 'offer.offer_id', '=', 'line.offer_id')
            ->whereIn('line.purchase_line_id', $allocations->pluck('purchase_line_id'))
            ->orderBy('line.purchase_line_id')->lockForUpdate()
            ->get(['line.*', 'purchase.receiving_outlet_id', 'purchase.supplier_id', 'offer.variant_id', 'offer.supplier_id as offer_supplier_id'])
            ->keyBy('purchase_line_id');
        $linesById = $lines->keyBy('order_line_id');

        $batches = DB::table('stock_batches')->whereIn('purchase_line_id', $allocations->pluck('purchase_line_id'))
            ->orderBy('batch_id')->lockForUpdate()->get()->keyBy('purchase_line_id');
        $reservations = DB::table('stock_reservations')->whereIn('order_line_id', $lines->pluck('order_line_id'))
            ->where('status', 'ACTIVE')->orderBy('reservation_id')->lockForUpdate()->get();
        self::require($reservations->count() === $allocations->count(), 'Active supplier reservations must cover the entire order.');
        foreach ($allocations as $allocation) {
            $purchase = $purchases->get($allocation->purchase_line_id);
            self::require($purchase
                && (int) $purchase->order_line_id === (int) $allocation->order_line_id
                && (int) $purchase->offer_id === (int) $allocation->offer_id
                && (int) $purchase->quantity_ordered === (int) $allocation->quantity
                && (int) $purchase->variant_id === (int) $linesById[$allocation->order_line_id]->variant_id
                && (int) $purchase->supplier_id === (int) $purchase->offer_supplier_id
                && (int) $purchase->receiving_outlet_id === (int) $order->fulfilling_outlet_id,
                'The supplier purchase no longer matches the original allocation.');
            $batch = $batches->get($allocation->purchase_line_id);
            $reservation = $batch ? $reservations->firstWhere('batch_id', $batch->batch_id) : null;
            self::require($batch && $batch->expiry_date >= self::today() && (int) $batch->quantity_received === (int) $allocation->quantity && $batch->quantity_remaining >= $allocation->quantity
                && $reservation && (int) $reservation->order_line_id === (int) $allocation->order_line_id
                && (int) $reservation->quantity_reserved === (int) $allocation->quantity,
                'A supplier receipt has expired or its reserved quantity no longer covers the allocation.');
        }
    }

    public function cancel(object $order, int $owner): void
    {
        $allocations = $this->allocations($order)->where('status', '!=', 'CANCELLED');
        $rows = (clone $allocations)->orderBy('id')->lockForUpdate()->get();
        self::require(! $rows->contains(fn ($row) => in_array($row->status, ['IN_PRODUCTION', 'RECEIVED'], true)),
            'A supplier has started production or delivered stock. Cancellation requires intervention.');
        $allocations->update(['status' => 'CANCELLED', 'closed_by' => $owner, 'closed_at' => now(), 'updated_at' => now()]);
    }
}
