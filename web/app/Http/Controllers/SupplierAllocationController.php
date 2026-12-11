<?php

namespace App\Http\Controllers;

use App\Services\PurchaseReceiving;
use App\Services\SupplierProcurement;
use App\Support\AccountAccess;
use App\Support\PriceAmount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SupplierAllocationController extends Controller
{
    public function __construct(private SupplierProcurement $procurement) {}

    private function owner(Request $request): int
    {
        $user = $request->user();
        abort_unless(AccountAccess::allows($user, 'BUSINESS_OWNER'), 403);
        return (int) $user->getAuthIdentifier();
    }

    public function show(Request $request, string $reference)
    {
        $this->owner($request);
        $order = DB::table('customer_orders')->where('order_reference', $reference)->first();
        abort_if($order === null, 404);
        abort_if(\App\Support\OnlineOrderType::usesOutletStock($order), 404);
        $lines = $this->procurement->lines($order)
            ->join('product_variants as v', 'v.variant_id', '=', 'customer_order_lines.variant_id')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->get(['customer_order_lines.*', 'p.name', 'v.weight_grams', 'v.sku']);
        $offers = $this->procurement->offers()->whereIn('offer.variant_id', $lines->pluck('variant_id'))
            ->orderBy('offer.unit_cost')->orderBy('offer.offer_id')
            ->get(['offer.*', 'supplier.name as name'])->groupBy('variant_id');
        $allocations = $this->procurement->allocations($order)
            ->leftJoin('purchase_lines as purchase', 'purchase.purchase_line_id', '=', 'supplier_allocations.purchase_line_id')
            ->join('supplier_offers as so', 'so.offer_id', '=', 'supplier_allocations.offer_id')
            ->join('suppliers as s', 's.supplier_id', '=', 'so.supplier_id')
            ->orderBy('supplier_allocations.id')->get(['supplier_allocations.*', 's.name', 'purchase.agreed_unit_cost']);
        $outlets = DB::table('outlets')->where('is_active', true)->orderBy('outlet_name')->get();
        $outlet = DB::table('outlets')->where('outlet_id', $order->fulfilling_outlet_id)->value('outlet_name');
        $order->fulfilling_outlet_name = $outlet;
        $active = $allocations->where('status', '!=', 'CANCELLED')->groupBy('order_line_id');
        $planIssues = collect();
        $today = SupplierProcurement::today();
        if (! $order->requested_fulfilment_date || ! $outlets->contains('outlet_id', $order->fulfilling_outlet_id)) {
            $planIssues->push('An active fulfilling outlet and requested date are required.');
        }
        if ($lines->isEmpty()) {
            $planIssues->push('This order has no items to allocate.');
        }
        foreach ($lines as $line) {
            $lineAllocations = $active->get($line->order_line_id, collect());
            $allocated = (int) $lineAllocations->sum('quantity');
            $label = $line->name.' · '.($line->weight_grams + 0).' g';
            if ($allocated !== (int) $line->quantity_ordered) {
                $difference = (int) $line->quantity_ordered - $allocated;
                $planIssues->push($label.($difference > 0 ? ' needs '.$difference.' more units.' : ' exceeds the order by '.abs($difference).' units.'));
            }
            foreach ($lineAllocations->where('status', 'DRAFT') as $draft) {
                $offer = $offers->get($line->variant_id, collect())->firstWhere('offer_id', $draft->offer_id);
                if (! $offer || $this->procurement->cost((string) $offer->unit_cost) !== (int) $draft->reviewed_cost_minor) {
                    $planIssues->push($label.' has a draft offer that needs price or availability review.');
                }
                if ($draft->required_on < $today || $draft->required_on > $order->requested_fulfilment_date) {
                    $planIssues->push($label.' has a draft deadline that needs updating.');
                }
            }
        }

        return view('owner.allocations', compact('order', 'lines', 'offers', 'allocations', 'outlets', 'planIssues'));
    }

    public function schedule(Request $request, string $reference)
    {
        $owner = $this->owner($request);
        $data = $request->validate([
            'requested_on' => ['required', 'date_format:Y-m-d'],
            'outlet_id' => ['required', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($reference, $data, $owner): void {
            $order = $this->procurement->order($reference);
            $this->procurement->open($order);
            SupplierProcurement::require($order->requested_fulfilment_date === null && $data['requested_on'] >= SupplierProcurement::today(), 'Only an unscheduled order can be scheduled with a current or future date.');
            $outlet = (int) $data['outlet_id'];
            SupplierProcurement::require($order->fulfilling_outlet_id === null || (int) $order->fulfilling_outlet_id === $outlet, 'Keep the existing fulfilling outlet.');
            $this->procurement->outlet($outlet);
            DB::table('customer_orders')->where('order_id', $order->order_id)->update([
                'fulfilling_outlet_id' => $outlet, 'requested_fulfilment_date' => $data['requested_on'],
                'procurement_scheduled_by' => $owner, 'procurement_scheduled_at' => now(),
            ]);
        }, 3);
        return back()->with('status', 'Legacy order schedule recorded.');
    }

    public function save(Request $request, string $reference, int $lineId)
    {
        $owner = $this->owner($request);
        $data = $request->validate([
            'offer' => ['required', 'regex:/\A[0-9]{1,18}:[0-9]{1,12}\z/'],
            'quantity' => ['required', 'integer', 'min:1', 'max:2147483647'],
            'required_on' => ['required', 'date_format:Y-m-d'],
            ...$this->pricingRules(),
            'allocation_id' => ['nullable', 'integer', 'min:1'],
        ]);
        DB::transaction(function () use ($reference, $lineId, $data, $owner): void {
            $order = $this->procurement->order($reference);
            $this->procurement->open($order);
            $this->procurement->outlet((int) $order->fulfilling_outlet_id);
            $this->procurement->deadline($order, $data['required_on']);
            $line = $this->procurement->lines($order)->where('order_line_id', $lineId)->first();
            abort_if($line === null, 404);
            [$offerId, $reviewed] = array_map('intval', explode(':', $data['offer']));
            $this->procurement->offer($offerId, (int) $line->variant_id, $reviewed);
            $drafts = $this->procurement->allocations($order)->where('order_line_id', $lineId)->where('status', '!=', 'CANCELLED');
            $rows = (clone $drafts)->orderBy('id')->lockForUpdate()->get();
            SupplierProcurement::require(! $rows->contains(fn ($row) => $row->status !== 'DRAFT'), 'Use reassignment for confirmed allocations.');
            $existing = isset($data['allocation_id']) ? $rows->firstWhere('id', $data['allocation_id']) : null;
            abort_if(isset($data['allocation_id']) && $existing === null, 404);
            SupplierProcurement::require($rows->where('id', '!=', $existing?->id)->sum('quantity') + $data['quantity'] <= $line->quantity_ordered, 'This allocation would exceed the ordered quantity.');
            $values = [
                'order_line_id' => $lineId, 'offer_id' => $offerId, 'reviewed_cost_minor' => $reviewed,
                'quantity' => $data['quantity'], 'required_on' => $data['required_on'],
                'changed_by' => $owner, 'updated_at' => now(),
                ...$this->pricingFields($data),
            ];
            if ($existing) {
                DB::table('supplier_allocations')->where('id', $existing->id)->update($values);
            } else {
                DB::table('supplier_allocations')->insert($values + ['created_at' => now()]);
            }
        }, 3);
        return back()->with('status', 'Draft allocation saved.');
    }

    public function confirm(Request $request, string $reference)
    {
        $owner = $this->owner($request);
        DB::transaction(function () use ($reference, $owner): void {
            $order = $this->procurement->order($reference);
            $this->procurement->open($order);
            $this->procurement->outlet((int) $order->fulfilling_outlet_id);
            $lines = $this->procurement->lines($order)->get()->keyBy('order_line_id');
            $rows = $this->procurement->allocations($order)->where('status', '!=', 'CANCELLED')
                ->orderBy('id')->lockForUpdate()->get();
            $this->procurement->exact($lines, $rows);
            foreach ($rows->where('status', 'DRAFT') as $row) {
                $this->procurement->deadline($order, $row->required_on);
                $offer = $this->procurement->offer((int) $row->offer_id, (int) $lines[$row->order_line_id]->variant_id, (int) $row->reviewed_cost_minor);
                $this->procurement->commit($order, $row, $offer, $owner);
            }
            DB::table('customer_orders')->where('order_id', $order->order_id)->update(['status' => 'SOURCING']);
        }, 3);
        return back()->with('status', 'Supplier allocation plan confirmed.');
    }

    public function remove(Request $request, string $reference, int $allocationId)
    {
        $this->owner($request);
        DB::transaction(function () use ($reference, $allocationId): void {
            $order = $this->procurement->order($reference);
            $this->procurement->open($order);
            abort_unless($this->procurement->allocations($order)->where('id', $allocationId)->where('status', 'DRAFT')->delete(), 404);
        }, 3);
        return back()->with('status', 'Draft allocation removed.');
    }

    public function replace(Request $request, string $reference, int $allocationId)
    {
        $owner = $this->owner($request);
        $data = $request->validate([
            'offer' => ['required', 'regex:/\A[0-9]{1,18}:[0-9]{1,12}\z/'],
            'required_on' => ['required', 'date_format:Y-m-d'],
            ...$this->pricingRules(),
        ]);
        DB::transaction(function () use ($reference, $allocationId, $data, $owner): void {
            $order = $this->procurement->order($reference);
            $this->procurement->open($order);
            $this->procurement->outlet((int) $order->fulfilling_outlet_id);
            $row = $this->procurement->allocations($order)->where('id', $allocationId)->lockForUpdate()->first();
            abort_if($row === null, 404);
            SupplierProcurement::require($row->status === 'ASSIGNED', 'Only an unstarted assignment can be reassigned.');
            $this->procurement->deadline($order, $data['required_on']);
            $variant = $this->procurement->lines($order)->where('order_line_id', $row->order_line_id)->value('variant_id');
            [$offerId, $reviewed] = array_map('intval', explode(':', $data['offer']));
            $offer = $this->procurement->offer($offerId, (int) $variant, $reviewed);
            SupplierProcurement::require((int) $row->offer_id !== $offerId, 'Select a different supplier.');
            $id = DB::table('supplier_allocations')->insertGetId([
                'order_line_id' => $row->order_line_id, 'offer_id' => $offerId, 'replaces_id' => $row->id,
                'quantity' => $row->quantity, 'required_on' => $data['required_on'], 'reviewed_cost_minor' => $reviewed,
                'changed_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
                ...$this->pricingFields($data),
            ]);
            DB::table('supplier_allocations')->where('id', $row->id)->update([
                'status' => 'CANCELLED', 'closed_by' => $owner, 'closed_at' => now(), 'updated_at' => now(),
            ]);
            $this->procurement->commit($order, (object) ['id' => $id, 'order_line_id' => $row->order_line_id, 'quantity' => $row->quantity, 'reviewed_cost_minor' => $reviewed, ...$this->pricingFields($data)], $offer, $owner);
        }, 3);
        return back()->with('status', 'Supplier assignment replaced.');
    }

    private function pricingRules(): array
    {
        return [
            'pricing_method' => ['sometimes', 'required', 'in:REGULAR,NEGOTIATED'],
            'negotiated_unit_cost' => ['exclude_unless:pricing_method,NEGOTIATED', 'required', 'numeric', PriceAmount::DECIMAL_RULE, 'gt:0'],
            'negotiation_note' => ['exclude_unless:pricing_method,NEGOTIATED', 'required', 'string', 'max:500'],
        ];
    }

    private function pricingFields(array $data): array
    {
        return [
            'pricing_method' => $data['pricing_method'] ?? 'REGULAR',
            'negotiated_unit_cost' => isset($data['negotiated_unit_cost'])
                ? PriceAmount::decimal(PriceAmount::minor((string) $data['negotiated_unit_cost'])) : null,
            'negotiation_note' => $data['negotiation_note'] ?? null,
        ];
    }

    public function receive(Request $request, string $reference, int $allocationId, PurchaseReceiving $receiving)
    {
        $owner = $this->owner($request);
        $data = $request->validate(['quantity' => ['required', 'integer', 'min:1'], 'expiry_date' => ['required', 'date_format:Y-m-d']]);
        DB::transaction(function () use ($reference, $allocationId, $data, $owner, $receiving): void {
            $order = $this->procurement->order($reference);
            $row = $this->procurement->allocations($order)->where('id', $allocationId)->lockForUpdate()->first();
            abort_if($row === null, 404);
            SupplierProcurement::require((int) $data['quantity'] === (int) $row->quantity, 'Receive the full assigned quantity in one receipt.');
            if ($row->status === 'RECEIVED') {
                $expiry = DB::table('stock_batches')->where('purchase_line_id', $row->purchase_line_id)->value('expiry_date');
                SupplierProcurement::require($expiry === $data['expiry_date'], 'This assignment was already received with a different expiry date.');
                return;
            }
            $this->procurement->open($order);
            SupplierProcurement::require(in_array($row->status, ['ASSIGNED', 'IN_PRODUCTION'], true), 'This assignment cannot be received.');
            SupplierProcurement::require($data['expiry_date'] >= max(SupplierProcurement::today(), $order->requested_fulfilment_date), 'Stock must be valid through the requested fulfilment date.');
            $this->procurement->outlet((int) $order->fulfilling_outlet_id);
            $line = DB::table('purchase_lines')->where('purchase_line_id', $row->purchase_line_id)->lockForUpdate()->first();
            SupplierProcurement::require($line && (int) $line->order_line_id === (int) $row->order_line_id
                && (int) $line->offer_id === (int) $row->offer_id && (int) $line->quantity_ordered === (int) $row->quantity, 'The purchase line does not match the assignment.');
            $variant = $this->procurement->lines($order)->where('order_line_id', $row->order_line_id)->value('variant_id');
            $offerMatches = DB::table('supplier_offers as offer')->join('purchases as purchase', 'purchase.supplier_id', '=', 'offer.supplier_id')
                ->where('offer.offer_id', $row->offer_id)->where('offer.variant_id', $variant)
                ->where('purchase.purchase_id', $line->purchase_id)->where('purchase.receiving_outlet_id', $order->fulfilling_outlet_id)->exists();
            SupplierProcurement::require($offerMatches, 'The supplier, product variant, or receiving outlet does not match this assignment.');
            $batch = $receiving->receive($line, (int) $order->fulfilling_outlet_id, $data['expiry_date'], $owner);
            DB::table('stock_reservations')->insert([
                'order_line_id' => $row->order_line_id, 'batch_id' => $batch,
                'quantity_reserved' => $row->quantity, 'status' => 'ACTIVE', 'reserved_at' => now(),
            ]);
            DB::table('supplier_allocations')->where('id', $row->id)->update(['status' => 'RECEIVED', 'received_at' => now(), 'updated_at' => now()]);
        }, 3);
        return back()->with('status', 'Supplier stock received and reserved for this order.');
    }

    public function supplier(Request $request)
    {
        $supplier = $this->activeSupplier($request);
        $assignments = DB::table('supplier_allocations as a')
            ->join('supplier_offers as so', 'so.offer_id', '=', 'a.offer_id')
            ->join('purchase_lines as pl', 'pl.purchase_line_id', '=', 'a.purchase_line_id')
            ->join('purchases as pu', 'pu.purchase_id', '=', 'pl.purchase_id')
            ->join('outlets as o', 'o.outlet_id', '=', 'pu.receiving_outlet_id')
            ->join('product_variants as v', 'v.variant_id', '=', 'so.variant_id')
            ->join('products as p', 'p.product_id', '=', 'v.product_id')
            ->where('pu.supplier_id', $supplier->supplier_id)->where('so.supplier_id', $supplier->supplier_id)
            ->whereNotNull('a.confirmed_at')->orderBy('a.required_on')->orderBy('a.id')
            ->paginate(20, ['a.id', 'a.status', 'a.quantity', 'a.required_on', 'pl.agreed_unit_cost', 'a.pricing_method', 'o.outlet_name', 'p.name', 'v.weight_grams']);
        return view('supplier.assignments', compact('assignments'));
    }

    private function activeSupplier(Request $request): object
    {
        abort_unless(AccountAccess::allows($request->user(), 'SUPPLIER'), 403);
        $supplier = DB::table('suppliers')->where('supplier_id', $request->user()->supplier_id)->where('is_active', true)->first();
        abort_if($supplier === null, 403);
        return $supplier;
    }

    public function start(Request $request, int $allocationId)
    {
        $supplier = $this->activeSupplier($request);
        DB::transaction(function () use ($supplier, $allocationId): void {
            $reference = DB::table('supplier_allocations as a')
                ->join('supplier_offers as so', 'so.offer_id', '=', 'a.offer_id')
                ->join('customer_order_lines as ol', 'ol.order_line_id', '=', 'a.order_line_id')
                ->join('customer_orders as o', 'o.order_id', '=', 'ol.order_id')
                ->where('a.id', $allocationId)->where('so.supplier_id', $supplier->supplier_id)->value('o.order_reference');
            abort_if($reference === null, 404);
            $order = $this->procurement->order($reference);
            $row = $this->procurement->allocations($order)->where('id', $allocationId)->lockForUpdate()->first();
            abort_if($row === null, 404);
            $this->procurement->open($order);
            $this->procurement->outlet((int) $order->fulfilling_outlet_id);
            $activeSupplier = DB::table('suppliers')->where('supplier_id', $supplier->supplier_id)
                ->where('is_active', true)->lockForUpdate()->first();
            abort_if($activeSupplier === null, 403);
            $ownedPurchase = DB::table('purchase_lines as line')->join('purchases as purchase', 'purchase.purchase_id', '=', 'line.purchase_id')
                ->where('line.purchase_line_id', $row->purchase_line_id)->where('purchase.supplier_id', $supplier->supplier_id)->exists();
            abort_if($row->purchase_line_id !== null && ! $ownedPurchase, 404);
            if ($row->status === 'IN_PRODUCTION') {
                return;
            }
            SupplierProcurement::require($row->status === 'ASSIGNED', 'Only an assigned commitment can start production.');
            DB::table('supplier_allocations')->where('id', $row->id)->update([
                'status' => 'IN_PRODUCTION', 'production_started_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
        return back()->with('status', 'Production started.');
    }
}
