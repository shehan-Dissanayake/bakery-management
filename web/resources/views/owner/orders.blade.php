<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Customer orders</title>
</head>
<body>
    <main>
        <h1>Customer orders</h1>

        <p><a href="{{ route('owner.users') }}">Staff and supplier accounts</a></p>
        <p><a href="{{ route('owner.catalog') }}">Catalog management</a></p>
        <p><a href="{{ route('owner.inventory') }}">Outlet inventory</a></p>
        <p><a href="{{ route('owner.dining-tables') }}">Dining table management</a></p>
        <p><a href="{{ route('dine-in.bookings') }}">Dine-in bookings</a></p>

        <form method="POST" action="{{ route('owner.logout') }}">
            @csrf
            <button type="submit">Sign out</button>
        </form>

        @if ($orders->isEmpty())
            <p>No customer orders yet.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Reference</th>
                        <th scope="col">Status</th>
                        <th scope="col">Submitted at</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($orders as $order)
                        <tr>
                            <td>
                                <a href="{{ route('owner.orders.show', ['order_reference' => $order->order_reference]) }}">
                                    {{ $order->order_reference }}
                                </a>
                            </td>
                            <td>{{ $order->status }}</td>
                            <td>{{ $order->submitted_at }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>

            {{ $orders->links() }}
        @endif
    </main>
</body>
</html>