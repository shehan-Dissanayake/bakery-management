<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bakery catalog</title>
</head>
<body>
    <main>
        <h1>Bakery catalog</h1>

        <p><a href="{{ route('catalog.cart') }}">View cart ({{ $cartCount }})</a></p>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if (session('order_reference'))
            <p role="status">
                Order submitted. Your reference is
                <strong>{{ session('order_reference') }}</strong>.
            </p>
        @endif

        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if ($items->isEmpty())
            <p>No products are available to browse yet.</p>
        @else
            <ul>
                @foreach ($items as $item)
                    <li>
                        <p>
                            {{ $item->name }}
                            —
                            {{ $item->formatted_weight }} g
                            —
                            Rs. {{ $item->unit_price }}
                        </p>

                        <form method="POST" action="{{ route('catalog.cart.add') }}">
                            @csrf

                            <input type="hidden" name="variant_id"
                                   value="{{ $item->variant_id }}">

                            <p>
                                <label>
                                    Quantity to add
                                    <input type="number" name="quantity" min="1"
                                           max="100" value="1" required>
                                </label>
                            </p>

                            <button type="submit">Add to cart</button>
                        </form>
                    </li>
                @endforeach
            </ul>

            {{ $items->links() }}
        @endif
    </main>
</body>
</html>