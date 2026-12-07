<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Supplier offers</title>
</head>
<body>
    <main>
        <h1>Supplier offers</h1>
        <p>Signed in as {{ $supplier->name }}</p>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if ($variants->isEmpty())
            <p>No active catalog variants are available.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Product</th>
                        <th scope="col">Weight</th>
                        <th scope="col">Your offer</th>
                        <th scope="col">Status</th>
                        <th scope="col">Submit or update</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($variants as $variant)
                        <tr>
                            <td>{{ $variant->product_name }}</td>
                            <td>{{ $variant->formatted_weight }} g</td>
                            <td>
                                @if ($variant->own_offer_id !== null)
                                    Rs. {{ $variant->formatted_unit_cost }}
                                @else
                                    No offer
                                @endif
                            </td>
                            <td>
                                @if ($variant->own_offer_id === null)
                                    Not submitted
                                @elseif ($variant->own_offer_is_active)
                                    Active
                                @else
                                    Inactive
                                @endif
                            </td>
                            <td>
                                <form method="POST" action="{{ route('supplier.offers.store') }}">
                                    @csrf
                                    <input type="hidden" name="variant_id" value="{{ $variant->variant_id }}">
                                    <label>
                                        Unit cost (Rs.)
                                        <input type="number" name="unit_cost"
                                               value="{{ (string) old('variant_id') === (string) $variant->variant_id ? old('unit_cost') : $variant->formatted_unit_cost }}"
                                               min="0.01" max="9999999999.99" step="0.01" required>
                                    </label>
                                    <button type="submit">
                                        {{ $variant->own_offer_id === null ? 'Submit offer' : 'Update offer' }}
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <form method="POST" action="{{ route('supplier.logout') }}">
            @csrf
            <button type="submit">Sign out</button>
        </form>
    </main>
</body>
</html>
