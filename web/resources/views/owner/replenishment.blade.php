<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Outlet replenishment</title>
</head>
<body>
    <main>
        <h1>Outlet replenishment</h1>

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

        <h2>Record a purchase</h2>
        @if ($variants->isEmpty())
            <p>No active product variants are available.</p>
        @else
            @foreach ($variants as $variant)
                <section>
                    <h3>{{ $variant->product_name }} — {{ rtrim(rtrim((string) $variant->weight_grams, '0'), '.') }} g</h3>
                    <p>SKU: {{ $variant->sku }}</p>

                    @if ($variant->lowest_offers->isEmpty())
                        <p>No active supplier offers are available for this variant.</p>
                    @elseif ($outlets->isEmpty())
                        <p>No active outlets are available.</p>
                    @else
                        <form method="POST" action="{{ route('owner.replenishment.store') }}">
                            @csrf
                            <input type="hidden" name="variant_id" value="{{ $variant->variant_id }}">
                            <input type="hidden" name="displayed_unit_cost" value="{{ $variant->lowest_offers->first()->displayed_unit_cost }}">

                            <label>
                                Lowest-cost supplier offer
                                <select name="offer_id" required>
                                    @foreach ($variant->lowest_offers as $offer)
                                        <option value="{{ $offer->offer_id }}" @selected((string) old('offer_id') === (string) $offer->offer_id)>
                                            {{ $offer->supplier_name }} — Rs. {{ $offer->formatted_unit_cost }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>

                            <label>
                                Outlet
                                <select name="outlet_id" required>
                                    <option value="">Select an active outlet</option>
                                    @foreach ($outlets as $outlet)
                                        <option value="{{ $outlet->outlet_id }}" @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                            {{ $outlet->outlet_name }}
                                        </option>
                                    @endforeach
                                </select>
                            </label>

                            <label>
                                Quantity
                                <input type="number" name="quantity" min="1" max="4294967295" value="{{ old('quantity') }}" required>
                            </label>
                            <button type="submit">Record replenishment purchase</button>
                        </form>
                    @endif
                </section>
            @endforeach
        @endif

        <h2>Replenishment purchases</h2>
        @if ($replenishments->isEmpty())
            <p>No replenishment purchases have been recorded.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Purchase line</th>
                        <th scope="col">Variant</th>
                        <th scope="col">Supplier</th>
                        <th scope="col">Quantity</th>
                        <th scope="col">Agreed unit cost</th>
                        <th scope="col">Assigned outlet</th>
                        <th scope="col">Receipt</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($replenishments as $purchase)
                        <tr>
                            <td>{{ $purchase->purchase_line_id }}</td>
                            <td>{{ $purchase->product_name }} — {{ rtrim(rtrim((string) $purchase->weight_grams, '0'), '.') }} g</td>
                            <td>{{ $purchase->supplier_name }}</td>
                            <td>{{ $purchase->quantity_ordered }}</td>
                            <td>Rs. {{ $purchase->formatted_unit_cost }}</td>
                            <td>{{ $purchase->outlet_name ?? 'Not assigned' }}</td>
                            <td>
                                @if ($purchase->batch_id !== null)
                                    Batch {{ $purchase->batch_id }} received: {{ $purchase->quantity_received }}
                                    units; expiry {{ $purchase->expiry_date }}
                                @elseif ($purchase->receiving_outlet_id === null)
                                    Assign an outlet before receiving this purchase.
                                @elseif (! $purchase->outlet_is_active)
                                    The assigned outlet is inactive. Reactivate it before receiving stock.
                                @else
                                    <form method="POST" action="{{ route('owner.replenishment.receive', ['purchase_line_id' => $purchase->purchase_line_id]) }}">
                                        @csrf
                                        <label>
                                            Batch expiry date
                                            <input type="date" name="expiry_date" value="{{ old('expiry_date') }}" required>
                                        </label>
                                        <button type="submit">Receive full quantity</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p><a href="{{ route('owner.inventory') }}">Back to outlet inventory</a></p>
        <p><a href="{{ route('owner.orders') }}">Back to customer orders</a></p>
    </main>
</body>
</html>
