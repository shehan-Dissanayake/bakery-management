<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Outlet inventory</title>
</head>
<body>
    <main>
        <h1>Outlet inventory</h1>

        <form method="GET" action="{{ route('owner.inventory') }}">
            <label>
                Outlet
                <select name="outlet_id">
                    <option value="">All outlets</option>
                    @foreach ($outlets as $outlet)
                        <option value="{{ $outlet->outlet_id }}" @selected((string) $selectedOutletId === (string) $outlet->outlet_id)>
                            {{ $outlet->outlet_name }}
                        </option>
                    @endforeach
                </select>
            </label>
            <button type="submit">Filter</button>
            @if ($selectedOutletId !== null)
                <a href="{{ route('owner.inventory') }}">Clear filter</a>
            @endif
        </form>

        <p><a href="{{ route('owner.replenishment') }}">Record outlet replenishment</a></p>

        @if ($inventoryByOutlet->isEmpty())
            <p>No inventory batches found.</p>
        @else
            @foreach ($inventoryByOutlet as $outlet)
                <section>
                    <h2>{{ $outlet->outlet_name }}</h2>

                    @foreach ($outlet->variants as $variant)
                        <section>
                            <h3>{{ $variant->product_name }} — {{ $variant->weight_grams }} g</h3>
                            <p>
                                On hand: {{ $variant->on_hand_quantity }};
                                actively reserved: {{ $variant->active_reserved_quantity }};
                                available to sell: {{ $variant->available_quantity }}
                            </p>

                            <table>
                                <thead>
                                    <tr>
                                        <th scope="col">Batch ID</th>
                                        <th scope="col">Expiry date</th>
                                        <th scope="col">On hand</th>
                                        <th scope="col">Actively reserved</th>
                                        <th scope="col">Available to sell</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($variant->batches as $batch)
                                        <tr>
                                            <td>{{ $batch->batch_id }}</td>
                                            <td>{{ $batch->expiry_date }}</td>
                                            <td>{{ $batch->on_hand_quantity }}</td>
                                            <td>{{ $batch->active_reserved_quantity }}</td>
                                            <td>{{ $batch->available_quantity }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </section>
                    @endforeach
                </section>
            @endforeach
        @endif

        <p><a href="{{ route('owner.orders') }}">Back to customer orders</a></p>
    </main>
</body>
</html>
