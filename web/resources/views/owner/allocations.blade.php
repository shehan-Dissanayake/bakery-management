@extends('layouts.internal')

@section('title', 'Supplier allocation')
@section('page-title', 'Supplier allocation')

@section('content')
    @php
        $reference = $order->order_reference;
        $open = in_array($order->status, ['SUBMITTED', 'SOURCING'], true);
        $active = $allocations->where('status', '!=', 'CANCELLED');
        $drafts = $active->where('status', 'DRAFT');
        $required = $lines->sum('quantity_ordered');
        $assigned = $active->sum('quantity');
        $received = $active->where('status', 'RECEIVED')->sum('quantity');
        $confirmed = $active->where('status', '!=', 'DRAFT');
        $progress = match (true) {
            $assigned === 0 => 'Not allocated',
            $assigned < $required => 'Partially allocated',
            $drafts->isNotEmpty() => 'Fully allocated · draft plan',
            $received === $required => 'All supplier allocations received',
            $received > 0 => 'Partially received',
            default => 'Allocations confirmed · awaiting supplier receipt',
        };
        $procurement = app(\App\Services\SupplierProcurement::class);
        $price = fn (int $minor) => \App\Support\PriceAmount::display($minor);
        $total = fn ($rows) => $price($rows->sum(fn ($row) => $row->quantity * $procurement->agreedMinor($row)));
        $difference = $active->sum(fn ($row) => $row->quantity * ($procurement->agreedMinor($row) - $row->reviewed_cost_minor));
    @endphp
    <div class="portal-stack">
        <section class="portal-panel procurement-overview">
            <div class="portal-panel__heading">
                <div>
                    <a class="portal-link" href="{{ route('owner.orders.show', $reference) }}">Back to order details</a>
                    <h2>{{ \App\Support\OrderNumber::fromId($order->order_id) }} · {{ ucfirst(strtolower($order->order_type)) }}</h2>
                </div>
                <x-internal.order-status :status="$order->status" />
            </div>
            <dl class="procurement-metrics">
                <div><dt>Fulfilling outlet</dt><dd>{{ $order->fulfilling_outlet_name ?? 'Not assigned' }}</dd></div>
                <div><dt>Requested date</dt><dd>{{ $order->requested_fulfilment_date ?? 'Not scheduled' }}</dd></div>
                <div><dt>Customer selling total</dt><dd>Rs. {{ number_format(isset($order->grand_total_minor) ? $order->grand_total_minor / 100 : $lines->sum(fn ($line) => $line->quantity_ordered * $line->selling_unit_price), 2) }}</dd></div>
                <div><dt>Confirmed procurement</dt><dd>{{ $total($confirmed) }}</dd></div>
            </dl>
            <dl class="procurement-metrics procurement-metrics--counts">
                <div><dt>Required units</dt><dd>{{ $required }}</dd></div>
                <div><dt>Allocated units</dt><dd>{{ $assigned }}</dd></div>
                <div><dt>Remaining units</dt><dd>{{ $lines->sum(fn ($line) => max(0, $line->quantity_ordered - $active->where('order_line_id', $line->order_line_id)->sum('quantity'))) }}</dd></div>
                <div><dt>Received units</dt><dd>{{ $received }}</dd></div>
            </dl>
            <div class="procurement-progress">
                <label>Allocation completion <strong>{{ $assigned }} / {{ $required }}</strong>
                    <progress max="{{ max(1, $required) }}" value="{{ min($assigned, $required) }}"></progress>
                </label>
                <label>Supplier receiving completion <strong>{{ $received }} / {{ $required }}</strong>
                    <progress max="{{ max(1, $required) }}" value="{{ min($received, $required) }}"></progress>
                </label>
            </div>
            <p><strong>{{ $progress }}</strong>@if ($drafts->isNotEmpty()) · Draft estimate {{ $total($drafts) }}@endif</p>

            @if ($difference !== 0)
                <p>{{ $difference < 0 ? 'Procurement savings' : 'Additional procurement cost' }} versus reviewed regular offers: {{ $price(abs($difference)) }}</p>
            @endif
            @if ($open && !$order->requested_fulfilment_date)
                <form method="POST" action="{{ route('owner.allocations.schedule', $reference) }}" class="portal-stack">
                    @csrf
                    <h3>Schedule this legacy order</h3>
                    <div class="portal-field"><label>Requested fulfilment date <input name="requested_on" type="date" min="{{ \App\Services\SupplierProcurement::today() }}" required></label></div>
                    <div class="portal-field"><label>Fulfilling outlet
                        <select name="outlet_id" required>
                            <option value="">Select an outlet</option>
                            @foreach ($outlets as $choice)
                                @if (!$order->fulfilling_outlet_id || $order->fulfilling_outlet_id === $choice->outlet_id)
                                    <option value="{{ $choice->outlet_id }}">{{ $choice->outlet_name }}</option>
                                @endif
                            @endforeach
                        </select>
                    </label></div>
                    <div><button class="portal-button">Record schedule</button></div>
                </form>
            @elseif ($open && $required > 0 && $received === $required)
                <form method="POST" action="{{ route('owner.orders.confirm', $reference) }}">
                    @csrf
                    <button class="portal-button">Confirm customer order</button>
                </form>
            @elseif ($open && ($drafts->isNotEmpty() || $confirmed->isEmpty()))
                <form method="POST" action="{{ route('owner.allocations.confirm', $reference) }}">
                    @csrf
                    <button class="portal-button" @disabled($planIssues->isNotEmpty())>Confirm supplier plan</button>
                    @if ($planIssues->isNotEmpty())
                        <ul class="procurement-issues">
                            @foreach ($planIssues->unique() as $issue)
                                <li>{{ $issue }}</li>
                            @endforeach
                        </ul>
                    @endif
                </form>
            @endif
        </section>
        @foreach ($lines as $line)
            @php
                $lineAllocations = $allocations->where('order_line_id', $line->order_line_id);
                $lineActive = $active->where('order_line_id', $line->order_line_id);
                $remaining = $line->quantity_ordered - $lineActive->sum('quantity');
            @endphp
            <section class="portal-panel procurement-line">
                <div>
                    <h2>{{ $line->name }} · {{ $line->weight_grams + 0 }} g</h2>
                    <p>{{ $line->sku }} · {{ $line->quantity_ordered }} ordered · {{ $lineActive->sum('quantity') }} allocated · {{ $remaining }} remaining · {{ $lineActive->where('status', 'RECEIVED')->sum('quantity') }} received</p>
                </div>
                <section aria-label="Supplier offer comparison" class="procurement-offers">
                    <h3>Eligible supplier offers</h3>
                    @if ($offers->has($line->variant_id))
                        <ul>
                            @foreach ($offers->get($line->variant_id) as $offer)
                                <li>
                                    <span>{{ $offer->name }}</span>
                                    <span>Rs. {{ number_format((float) $offer->unit_cost, 2) }} per unit @if ($loop->first)<strong class="procurement-badge" data-state="RECEIVED">Lowest</strong>@endif</span>
                                </li>
                            @endforeach
                        </ul>
                    @else
                        <p>No eligible suppliers for this variant.</p>
                    @endif
                </section>
                @foreach ($lineAllocations as $row)
                    <article class="procurement-card">
                        @php($state = $row->status === 'CANCELLED' && $allocations->contains('replaces_id', $row->id) ? 'REPLACED' : $row->status)
                        <div class="procurement-card__heading">
                            <div><strong>{{ $row->name }}</strong><div>{{ $line->name }} · {{ $line->weight_grams + 0 }} g</div></div>
                            <span class="procurement-badge" data-state="{{ $state }}">{{ ucfirst(strtolower(str_replace('_', ' ', $state))) }}</span>
                        </div>
                        <dl class="procurement-metrics">
                            <div><dt>Quantity</dt><dd>{{ $row->quantity }} units</dd></div>
                            <div><dt>{{ $state === 'DRAFT' ? 'Reviewed unit cost' : 'Agreed unit cost' }}</dt><dd>{{ $price($procurement->agreedMinor($row)) }}</dd></div>
                            <div><dt>Procurement subtotal</dt><dd>{{ $total(collect([$row])) }}</dd></div>
                            <div><dt>Supplier deadline</dt><dd>{{ $row->required_on }}</dd></div>
                        </dl>
                        @if ($row->pricing_method === 'NEGOTIATED')
                            @php($unitDifference = $procurement->agreedMinor($row) - $row->reviewed_cost_minor)
                            <div>
                                <span class="procurement-badge">Negotiated</span>
                                <p>Regular offer at review {{ $price($row->reviewed_cost_minor) }} · {{ $price(abs($unitDifference)) }} {{ $unitDifference < 0 ? 'less' : 'more' }} per unit · {{ $price(abs($unitDifference * $row->quantity)) }} {{ $unitDifference < 0 ? 'savings' : 'additional cost' }}</p>
                                <p>{{ $row->negotiation_note }}</p>
                            </div>
                        @endif
                        @if ($row->replaces_id)<p>Replaces assignment #{{ $row->replaces_id }}</p>@endif
                        @if ($state === 'IN_PRODUCTION')
                            <p>Reassignment is locked because production has started.</p>
                        @endif
                        @if ($open && $row->status === 'DRAFT')
                            <details>
                                <summary>Edit draft</summary>
                                <form class="procurement-form" method="POST" action="{{ route('owner.allocations.save', [$reference, $line->order_line_id]) }}">
                                    @csrf
                                    <input type="hidden" name="allocation_id" value="{{ $row->id }}">
                                    @include('owner.allocation-fields', ['replacing' => false, 'maximum' => $remaining + $row->quantity])
                                    <div><button class="portal-button">Save draft</button></div>
                                </form>
                                <form method="POST" action="{{ route('owner.allocations.remove', [$reference, $row->id]) }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="portal-button portal-button--danger">Remove draft</button>
                                </form>
                            </details>
                        @elseif ($open && in_array($row->status, ['ASSIGNED', 'IN_PRODUCTION'], true))
                            <details>
                                <summary class="portal-button portal-button--quiet">Receive full allocation</summary>
                                <form class="procurement-form" method="POST" action="{{ route('owner.allocations.receive', [$reference, $row->id]) }}">
                                    @csrf
                                    <input type="hidden" name="quantity" value="{{ $row->quantity }}">
                                    <div class="portal-field"><label>Expiry date <input type="date" name="expiry_date" min="{{ max($order->requested_fulfilment_date, \App\Services\SupplierProcurement::today()) }}" required></label></div>
                                    <div><button class="portal-button">Receive {{ $row->quantity }} units</button></div>
                                </form>
                            </details>
                            @if ($row->status === 'ASSIGNED')
                                <details>
                                    <summary class="portal-button portal-button--quiet">Reassign supplier</summary>
                                    <form class="procurement-form" method="POST" action="{{ route('owner.allocations.replace', [$reference, $row->id]) }}">
                                        @csrf
                                        @include('owner.allocation-fields', ['replacing' => true])
                                        <div><button class="portal-button">Replace assignment</button></div>
                                    </form>
                                </details>
                            @endif
                        @endif
                    </article>
                @endforeach
                @if ($open && $order->requested_fulfilment_date && $remaining > 0 && $offers->has($line->variant_id))
                    <form class="procurement-form" method="POST" action="{{ route('owner.allocations.save', [$reference, $line->order_line_id]) }}">
                        @csrf
                        @include('owner.allocation-fields', ['row' => null, 'replacing' => false, 'maximum' => $remaining])
                        <div><button class="portal-button">Add draft allocation</button></div>
                    </form>
                @endif
            </section>
        @endforeach
    </div>
    <script>
        document.querySelectorAll('[data-procurement-quantity]').forEach((input) => {
            const feedback = input.parentElement.querySelector('[data-quantity-feedback]');
            input.addEventListener('input', () => {
                const quantity = input.valueAsNumber;
                const maximum = Number(input.max);
                feedback.textContent = input.validity.rangeOverflow
                    ? 'Reduce the quantity by ' + (quantity - maximum) + ' units.'
                    : input.validity.valid && quantity < maximum
                        ? (maximum - quantity) + ' units would still need allocation.'
                        : '';
            });
        });

        document.querySelectorAll('[data-procurement-preview]').forEach((preview) => {
            const form = preview.closest('form');
            const method = form.elements.pricing_method;
            const offer = form.elements.offer;
            const unit = form.elements.negotiated_unit_cost;
            const quantity = form.elements.quantity;
            const fields = form.querySelectorAll('[data-negotiation-field]');
            const currency = (value) => {
                const whole = value / 100n;
                return 'Rs. ' + whole.toLocaleString('en-LK') + '.' + (value % 100n).toString().padStart(2, '0');
            };

            function update() {
                const special = method.value === 'NEGOTIATED';
                fields.forEach((field) => {
                    field.hidden = !special;
                    field.querySelector('input').required = special;
                    field.querySelector('input').disabled = !special;
                });

                if (!offer.value) {
                    preview.textContent = 'Select a supplier to compare pricing.';
                    return;
                }

                const regular = BigInt(offer.value.split(':')[1]);
                const entered = unit.value.match(/^([0-9]{1,10})(?:\.([0-9]{1,2}))?$/);
                const agreed = special ? (entered ? BigInt(entered[1] + (entered[2] ?? '').padEnd(2, '0')) : 0n) : regular;
                const unitsText = quantity?.value ?? preview.dataset.fixedQuantity;
                const units = /^\d+$/.test(unitsText) ? BigInt(unitsText) : 0n;
                const standard = 'Current regular offer ' + currency(regular) + ' per unit.';
                if (agreed <= 0n) {
                    preview.textContent = standard + ' Enter the agreed price to compare.';
                    return;
                }

                const delta = agreed - regular;
                const absolute = delta < 0n ? -delta : delta;
                const difference = special && delta !== 0n
                    ? ' ' + currency(absolute) + (delta < 0n ? ' less' : ' more') + ' per unit.'
                    : '';
                const impact = special && delta !== 0n && units > 0n
                    ? ' ' + (delta < 0n ? 'Savings ' : 'Additional cost ') + currency(absolute * units) + '.'
                    : '';
                preview.textContent = standard
                    + (special ? ' Agreed price ' + currency(agreed) + ' per unit.' : '')
                    + difference + (units > 0n ? ' Procurement subtotal ' + currency(agreed * units) + '.' : '') + impact;
            }

            form.addEventListener('input', update);
            form.addEventListener('change', update);
            update();
        });
    </script>
@endsection
