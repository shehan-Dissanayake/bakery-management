@extends('layouts.internal')

@section('title', 'Order '.$orderNumber)
@section('page-eyebrow', 'Owner workspace')
@section('page-title', 'Order details')
@section('page-description', 'Review the submitted order, saved customer details, supplier offers, and fulfillment status.')

@section('content')
    <div class="portal-stack">
        <section class="portal-panel" aria-labelledby="order-overview-title">
            <div class="portal-panel__heading">
                <div>
                    <h2 id="order-overview-title">{{ $orderNumber }}</h2>
                    <p>Order number is a short display label. Use the full reference below for POS matching and links.</p>
                </div>
                <span class="portal-status">{{ $order->status }}</span>
            </div>

            <dl class="walk-in-summary-grid">
                <div>
                    <dt>Order number</dt>
                    <dd>{{ $orderNumber }}</dd>
                </div>
                <div>
                    <dt>Submitted at</dt>
                    <dd>{{ $order->submitted_at }}</dd>
                </div>
                <div>
                    <dt>Customer</dt>
                    <dd>{{ $order->customer_name }} · {{ $order->customer_phone }}</dd>
                </div>
                <div>
                    <dt>Fulfilling outlet</dt>
                    <dd>{{ $order->fulfilling_outlet_name ?? 'Not assigned' }}</dd>
                </div>
            </dl>

            <div class="portal-field portal-space-bottom">
                <label for="full-order-reference">Full order reference</label>
                <input id="full-order-reference" type="text" value="{{ $order->order_reference }}" readonly
                       aria-describedby="order-reference-help">
                <small id="order-reference-help">Select and copy this full value when matching a POS import. Existing links and lookups continue to use it.</small>
            </div>

            <div class="portal-form__actions">
                @if ($can_confirm_order)
                    <form class="portal-form" method="POST" action="{{ route('owner.orders.confirm', ['order_reference' => $order->order_reference]) }}">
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
                        @else
                            <p>Fulfilling outlet is assigned to {{ $order->fulfilling_outlet_name ?? 'outlet #'.$order->fulfilling_outlet_id }} and cannot be changed here.</p>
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
        </section>

        <section class="portal-panel" aria-labelledby="order-lines-title">
            <div class="portal-panel__heading">
                <div>
                    <h2 id="order-lines-title">Order lines</h2>
                    <p>Current reservations and supplier offers are shown alongside each submitted item.</p>
                </div>
            </div>

            @if ($lines->isEmpty())
                <div class="portal-empty-state">
                    <strong>This order has no lines</strong>
                    <p>There are no product items to fulfill.</p>
                </div>
            @else
                <div class="portal-table-wrap">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Product</th>
                                <th scope="col">Weight</th>
                                <th scope="col">Quantity</th>
                                <th scope="col">Unit price</th>
                                <th scope="col">Line total</th>
                                <th scope="col">Reserved quantity</th>
                                <th scope="col">Supplier offers and purchases</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($lines as $line)
                                <tr>
                                    <td><strong>{{ $line->product_name }}</strong></td>
                                    <td>{{ $line->formatted_weight }} g</td>
                                    <td>{{ $line->quantity_ordered }}</td>
                                    <td>Rs. {{ $line->formatted_unit_price }}</td>
                                    <td>Rs. {{ $line->formatted_line_total }}</td>
                                    <td>{{ $line->reserved_quantity }}</td>
                                    <td>
                                        @if ($line->recorded_purchases->isNotEmpty())
                                            <ul>
                                                @foreach ($line->recorded_purchases as $purchase)
                                                    <li>
                                                        <strong>Recorded supplier purchase: {{ $purchase->supplier_name }}</strong> ·
                                                        quantity {{ $purchase->quantity_ordered }} ·
                                                        agreed unit cost Rs. {{ $purchase->formatted_agreed_unit_cost }}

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
                                                        @elseif ($purchase->available_outlets->isEmpty())
                                                            @if ($purchase->receiving_outlet_id !== null)
                                                                <p>The purchase receiving outlet is inactive. Reactivate it before receiving stock.</p>
                                                            @else
                                                                <p>No active receiving outlets are available.</p>
                                                            @endif
                                                        @else
                                                            <form class="portal-form portal-space-top" method="POST" action="{{ route('owner.orders.purchase-lines.receive', ['order_reference' => $order->order_reference, 'purchase_line_id' => $purchase->purchase_line_id]) }}">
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

                                        @if ($line->offers->isEmpty())
                                            <p>No active supplier offers for this item.</p>
                                        @else
                                            <ul>
                                                @foreach ($line->offers as $offer)
                                                    <li>
                                                        {{ $offer->supplier_name }} — Rs. {{ $offer->formatted_unit_cost }}
                                                        @if ($offer->is_lowest_price)
                                                            <strong>{{ $offer->lowest_price_is_tied ? 'Lowest (tie)' : 'Lowest' }}</strong>
                                                        @endif
                                                        @if ($offer->is_lowest_price && $can_record_purchases && $line->recorded_purchases->isEmpty())
                                                            <form class="portal-space-top" method="POST" action="{{ route('owner.orders.purchase.store', ['order_reference' => $order->order_reference, 'order_line_id' => $line->order_line_id]) }}">
                                                                @csrf
                                                                <input type="hidden" name="offer_id" value="{{ $offer->offer_id }}">
                                                                <input type="hidden" name="displayed_unit_cost" value="{{ $offer->displayed_unit_cost }}">
                                                                <button class="portal-button" type="submit">
                                                                    Record purchase with {{ $offer->supplier_name }} at Rs. {{ $offer->formatted_unit_cost }}
                                                                </button>
                                                            </form>
                                                        @endif
                                                    </li>
                                                @endforeach
                                            </ul>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="walk-in-total">
                <span>Order total</span>
                <strong>Rs. {{ $formatted_order_total }}</strong>
            </div>
            <a class="portal-link" href="{{ route('owner.orders') }}">Back to customer orders</a>
        </section>
    </div>
@endsection
