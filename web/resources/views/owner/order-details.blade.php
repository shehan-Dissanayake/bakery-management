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

        <p><strong>Status:</strong> {{ $order->status }}</p>
        <p><strong>Submitted at:</strong> {{ $order->submitted_at }}</p>
        <p><strong>Customer name:</strong> {{ $order->customer_name }}</p>
        <p><strong>Phone number:</strong> {{ $order->customer_phone }}</p>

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
                            <td>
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
