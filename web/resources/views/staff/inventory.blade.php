<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $outlet->outlet_name }} inventory</title>
</head>
<body>
    <main>
        <h1>{{ $outlet->outlet_name }} inventory</h1>
        <p>Read-only inventory for your assigned outlet.</p>

        @if ($inventoryByOutlet->isEmpty())
            <p>No inventory batches found for this outlet.</p>
        @else
            @foreach ($inventoryByOutlet as $outletInventory)
                @foreach ($outletInventory->variants as $variant)
                    <section>
                        <h2>{{ $variant->product_name }} — {{ $variant->weight_grams }} g</h2>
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
            @endforeach
        @endif

        <p><a href="{{ route('staff.dashboard') }}">Back to outlet dashboard</a></p>
    </main>
</body>
</html>
