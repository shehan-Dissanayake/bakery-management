<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Order {{ $order->order_reference }}</title>
</head>
<body>
    <main>
        <h1>Order {{ $order->order_reference }}</h1>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <div role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <p><strong>Status:</strong> {{ $order->status }}</p>
        <p><strong>Submitted at:</strong> {{ $order->submitted_at }}</p>
        <p><strong>Customer name:</strong> {{ $order->customer_name }}</p>
        <p><strong>Phone number:</strong> {{ $order->customer_phone }}</p>
        <p><strong>Fulfilling outlet:</strong> {{ $order->fulfilling_outlet_name ?? 'Not assigned' }}</p>

        @if ($can_confirm_order)
            <form method="POST" action="{{ route('owner.orders.confirm', ['order_reference' => $order->order_reference]) }}">
                @csrf
                @if ($order->fulfilling_outlet_id === null)
                    <label>
                        Fulfilling outlet
                        <select name="outlet_id" required>
                            <option value="">Select an active outlet</option>
                            @foreach ($activeOutlets as $outlet)
                                <option value="{{ $outlet->outlet_id }}"
                                    @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                    {{ $outlet->outlet_name }}
                                </option>
                            @endforeach
                        </select>
                    </label>
                    @if ($activeOutlets->isEmpty())
                        <p>No active outlets are available for fulfillment.</p>
                    @endif
                @else
                    <p>Fulfilling outlet is assigned to {{ $order->fulfilling_outlet_name ?? 'outlet #'.$order->fulfilling_outlet_id }} and cannot be changed here.</p>
                @endif
                <button type="submit">Confirm order and reserve stock</button>
            </form>
        @endif
        @if ($can_fulfill_order)
            <form method="POST" action="{{ route('owner.orders.fulfill', ['order_reference' => $order->order_reference]) }}">
                @csrf
                <button type="submit">Mark as fulfilled</button>
            </form>
        @endif
        @if ($can_cancel_order)
            <form method="POST" action="{{ route('owner.orders.cancel', ['order_reference' => $order->order_reference]) }}" onsubmit="return confirm('Cancel this order?');">
                @csrf
                <button type="submit">Cancel order</button>
            </form>
        @endif

        <h2>Order lines</h2>
        @if ($lines->isEmpty())
            <p>This order has no lines.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">Weight</th>
                        <th scope="col">Quantity</th>
                        <th scope="col">Unit price</th>
                        <th scope="col">Line total</th>
                        <th scope="col">Reserved quantity</th>
                        <th scope="col">Active supplier offers</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr>
                            <td>{{ $line->product_name }}</td>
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
                                                Recorded supplier purchase: {{ $purchase->supplier_name }};
                                                quantity {{ $purchase->quantity_ordered }};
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
                                                        <p>The purchase's receiving outlet is inactive. Reactivate it before receiving stock.</p>
                                                    @else
                                                        <p>No active receiving outlets are available.</p>
                                                    @endif
                                                @else
                                                    <form method="POST" action="{{ route('owner.orders.purchase-lines.receive', ['order_reference' => $order->order_reference, 'purchase_line_id' => $purchase->purchase_line_id]) }}">
                                                        @csrf
                                                        <p>Quantity to receive: {{ $purchase->quantity_ordered }}</p>
                                                        <label>
                                                            Receiving outlet
                                                            <select name="outlet_id" required>
                                                                @foreach ($purchase->available_outlets as $outlet)
                                                                    <option value="{{ $outlet->outlet_id }}" @selected((int) $outlet->outlet_id === (int) $purchase->receiving_outlet_id)>
                                                                        {{ $outlet->outlet_name }}
                                                                    </option>
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                        <label>
                                                            Batch expiry date
                                                            <input type="date" name="expiry_date" value="{{ old('expiry_date') }}" required>
                                                        </label>
                                                        <button type="submit">Receive stock</button>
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
                                                    <form method="POST" action="{{ route('owner.orders.purchase.store', ['order_reference' => $order->order_reference, 'order_line_id' => $line->order_line_id]) }}">
                                                        @csrf
                                                        <input type="hidden" name="offer_id" value="{{ $offer->offer_id }}">
                                                        <input type="hidden" name="displayed_unit_cost" value="{{ $offer->displayed_unit_cost }}">
                                                        <button type="submit">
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
        @endif

        <p><strong>Order total:</strong> Rs. {{ $formatted_order_total }}</p>

        <p><a href="{{ route('owner.orders') }}">Back to customer orders</a></p>
    </main>
</body>
</html>
