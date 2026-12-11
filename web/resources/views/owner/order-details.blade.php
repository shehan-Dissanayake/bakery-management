@extends('layouts.internal')

@section('title', 'Order '.$orderNumber)
@section('page-title', 'Order '.$orderNumber)

@section('content')
    <div class="portal-stack">
        <section class="portal-panel" aria-label="Order summary">
            <div class="portal-panel__heading">
                <div>
                    <h2>{{ $order->customer_name }}</h2>
                    <p>{{ $order->customer_phone }} · {{ substr($order->submitted_at, 0, 19) }}</p>
                    <p>{{ ucfirst(strtolower($order->order_type ?? 'STANDARD')) }} order</p>
                    @if (! \App\Support\OnlineOrderType::usesOutletStock($order) && in_array($order->status, ['SUBMITTED', 'SOURCING'], true))
                        <p>Supplier allocation is required before this order can be fulfilled.</p>
                    @endif
                    @if ($order->fulfilling_outlet_id !== null)
                        <p>Outlet: {{ $order->fulfilling_outlet_name ?? '#'.$order->fulfilling_outlet_id }}</p>
                    @endif
                </div>
                <x-internal.order-status :status="$order->status" />
            </div>

            <section aria-label="Fulfilment information">
                <h3>Fulfilment information</h3>
                @include('shared.order-fulfilment', ['order' => $order])
            </section>

            @if ($canManage)
                <div class="portal-form__actions portal-order-actions">
                    @if ($can_confirm_order)
                        <form class="portal-form__actions" method="POST" action="{{ route('owner.orders.confirm', ['order_reference' => $order->order_reference]) }}">
                            @csrf
                            @if ($order->fulfilling_outlet_id === null)
                                <div class="portal-field">
                                    <label for="fulfilling_outlet_id">Fulfilling outlet</label>
                                    <select id="fulfilling_outlet_id" name="outlet_id" required>
                                        <option value="">Select an active outlet</option>
                                        @foreach ($activeOutlets as $outlet)
                                            <option value="{{ $outlet->outlet_id }}"
                                                @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                                {{ $outlet->outlet_name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                @if ($activeOutlets->isEmpty())
                                    <p>No active outlets are available for fulfillment.</p>
                                @endif
                            @endif
                            <button class="portal-button" type="submit">Confirm order and reserve stock</button>
                        </form>
                    @endif
                    @if ($can_fulfill_order)
                        <form method="POST" action="{{ route('owner.orders.fulfill', ['order_reference' => $order->order_reference]) }}">
                            @csrf
                            <button class="portal-button portal-button--success" type="submit">Mark as fulfilled</button>
                        </form>
                    @endif
                    @if ($can_cancel_order)
                        <form method="POST" action="{{ route('owner.orders.cancel', ['order_reference' => $order->order_reference]) }}" onsubmit="return confirm('Cancel this order?');">
                            @csrf
                            <button class="portal-button portal-button--danger" type="submit">Cancel order</button>
                        </form>
                    @endif
                </div>

                <details class="portal-space-top">
                    <summary>POS import reference</summary>
                    <div class="portal-field portal-space-top">
                        <label for="full-order-reference">Full order reference</label>
                        <input id="full-order-reference" type="text" value="{{ $order->order_reference }}" readonly>
                    </div>
                </details>
            @endif

        </section>

        <section class="portal-panel" aria-labelledby="order-lines-title">
            <h2 id="order-lines-title">Order items</h2>

            @if ($lines->isEmpty())
                <div class="portal-empty-state">
                    <strong>This order has no lines</strong>
                    <p>There are no product items to fulfill.</p>
                </div>
            @else
                <ul class="portal-order-items">
                    @foreach ($lines as $line)
                        <li @class(['portal-order-item', 'portal-order-item--read-only' => ! $canManage])>
                            <div>
                                <h3>{{ $line->product_name }} · {{ $line->formatted_weight }} g</h3>
                                <dl class="portal-order-item__numbers">
                                    <div><dt>Ordered</dt><dd>{{ $line->quantity_ordered }}</dd></div>
                                    <div><dt>Reserved quantity</dt><dd>{{ $line->reserved_quantity }}</dd></div>
                                    <div><dt>Unit price</dt><dd>Rs. {{ $line->formatted_unit_price }}</dd></div>
                                    <div><dt>Line total</dt><dd>Rs. {{ $line->formatted_line_total }}</dd></div>
                                    @if (isset($line->packaging_name))
                                        <div><dt>Packaging</dt><dd>{{ $line->packaging_name }} · {{ $line->packaging_boxes }} {{ Str::plural('box', $line->packaging_boxes) }} · Rs. {{ number_format($line->packaging_charge_minor / 100, 2) }}</dd></div>
                                    @endif
                                </dl>
                            </div>

                            @if ($canManage)
                                <div class="portal-order-source">
                                    @if ($line->recorded_purchases->isNotEmpty())
                                        <ul class="portal-order-offers">
                                            @foreach ($line->recorded_purchases as $purchase)
                                                <li>
                                                    <span class="portal-status">
                                                        @if ($purchase->stock_batches->isNotEmpty())
                                                            {{ $purchase->stock_batches->sum('quantity_received') }} units received
                                                        @else
                                                            Awaiting stock
                                                        @endif
                                                    </span>
                                                    <details class="portal-space-top">
                                                        <summary>Purchase details</summary>
                                                        <p>
                                                            {{ $purchase->supplier_name }} · quantity {{ $purchase->quantity_ordered }} ·
                                                            agreed unit cost Rs. {{ $purchase->formatted_agreed_unit_cost }}
                                                        </p>

                                                        @if ($purchase->stock_batches->isNotEmpty())
                                                            <ul>
                                                                @foreach ($purchase->stock_batches as $batch)
                                                                    <li>
                                                                        Received at {{ $purchase->receiving_outlet_name }};
                                                                        quantity {{ $batch->quantity_received }};
                                                                        expiry date {{ $batch->expiry_date }}
                                                                    </li>
                                                                @endforeach
                                                            </ul>
                                                        @endif
                                                    </details>

                                                    @if ($purchase->stock_batches->isEmpty() && $purchase->available_outlets->isEmpty())
                                                        @if ($purchase->receiving_outlet_id !== null)
                                                            <p>The purchase receiving outlet is inactive. Reactivate it before receiving stock.</p>
                                                        @else
                                                            <p>No active receiving outlets are available.</p>
                                                        @endif
                                                    @elseif ($purchase->stock_batches->isEmpty())
                                                        <form class="portal-form__actions portal-space-top" method="POST" action="{{ route('owner.orders.purchase-lines.receive', ['order_reference' => $order->order_reference, 'purchase_line_id' => $purchase->purchase_line_id]) }}">
                                                            @csrf
                                                            <p>Quantity to receive: {{ $purchase->quantity_ordered }}</p>
                                                            <div class="portal-field">
                                                                <label for="receiving_outlet_{{ $purchase->purchase_line_id }}">Receiving outlet</label>
                                                                <select id="receiving_outlet_{{ $purchase->purchase_line_id }}" name="outlet_id" required>
                                                                    @foreach ($purchase->available_outlets as $outlet)
                                                                        <option value="{{ $outlet->outlet_id }}" @selected((int) $outlet->outlet_id === (int) $purchase->receiving_outlet_id)>
                                                                            {{ $outlet->outlet_name }}
                                                                        </option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                            <div class="portal-field">
                                                                <label for="batch_expiry_{{ $purchase->purchase_line_id }}">Batch expiry date</label>
                                                                <input id="batch_expiry_{{ $purchase->purchase_line_id }}" type="date" name="expiry_date" value="{{ old('expiry_date') }}" required>
                                                            </div>
                                                            <button class="portal-button portal-button--success" type="submit">Receive stock</button>
                                                        </form>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                    @if ($line->offers->isEmpty() && $line->recorded_purchases->isEmpty())
                                        <p>No active supplier offers for this item.</p>
                                    @elseif ($line->offers->isNotEmpty())
                                        @php([$lowestOffers, $otherOffers] = $line->offers->partition('is_lowest_price'))
                                        @if ($line->recorded_purchases->isNotEmpty() || ! $can_record_purchases)
                                            <details>
                                                <summary>Compare supplier offers</summary>
                                        @else
                                            <p><strong>Buy for this order</strong></p>
                                        @endif
                                        <ul class="portal-order-offers">
                                            @foreach ($lowestOffers as $offer)
                                                <li>
                                                    <span>{{ $offer->supplier_name }} · Rs. {{ $offer->formatted_unit_cost }} per unit</span>
                                                    <span class="portal-status">{{ $offer->lowest_price_is_tied ? 'Lowest (tie)' : 'Lowest' }}</span>
                                                    @if ($can_record_purchases && $line->recorded_purchases->isEmpty())
                                                        <form method="POST" action="{{ route('owner.orders.purchase.store', ['order_reference' => $order->order_reference, 'order_line_id' => $line->order_line_id]) }}">
                                                            @csrf
                                                            <input type="hidden" name="offer_id" value="{{ $offer->offer_id }}">
                                                            <input type="hidden" name="displayed_unit_cost" value="{{ $offer->displayed_unit_cost }}">
                                                            <button class="portal-button" type="submit" aria-label="Record purchase with {{ $offer->supplier_name }} at Rs. {{ $offer->formatted_unit_cost }}">Record purchase</button>
                                                        </form>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                        @if ($otherOffers->isNotEmpty())
                                            <details>
                                                <summary>Other offers ({{ $otherOffers->count() }})</summary>
                                                <ul class="portal-order-offers">
                                                    @foreach ($otherOffers as $offer)
                                                        <li>{{ $offer->supplier_name }} · Rs. {{ $offer->formatted_unit_cost }} per unit</li>
                                                    @endforeach
                                                </ul>
                                            </details>
                                        @endif
                                        @if ($line->recorded_purchases->isNotEmpty() || ! $can_record_purchases)
                                            </details>
                                        @endif
                                    @endif
                                </div>
                            @endif

                        </li>
                    @endforeach
                </ul>
            @endif

            <div class="walk-in-total">
                <span>Order total</span>
                <strong>Rs. {{ isset($order->grand_total_minor) ? number_format($order->grand_total_minor / 100, 2) : $formatted_order_total }}</strong>
            </div>
            @if (isset($order->packaging_total_minor))
                <p>Products Rs. {{ number_format($order->product_subtotal_minor / 100, 2) }} · Packaging Rs. {{ number_format($order->packaging_total_minor / 100, 2) }}</p>
            @endif
            <a class="portal-link" href="{{ route($canManage ? 'owner.orders' : 'staff.orders') }}">Back to customer orders</a>
        </section>
    </div>
@endsection
