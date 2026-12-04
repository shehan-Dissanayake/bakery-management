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
                            {{ rtrim(rtrim((string) $item->weight_grams, '0'), '.') }} g
                            —
                            Rs. {{ $item->unit_price }}
                        </p>

                        <form method="POST" action="{{ route('catalog.orders.store') }}">
                            @csrf

                            <input type="hidden" name="variant_id"
                                   value="{{ $item->variant_id }}">

                            <input type="hidden" name="submission_key"
                                   value="{{ \Illuminate\Support\Str::uuid() }}">

                            <p>
                                <label>
                                    Quantity
                                    <input type="number" name="quantity" min="1"
                                           max="100" value="1" required>
                                </label>
                            </p>

                            <p>
                                <label>
                                    Name
                                    <input type="text" name="customer_name"
                                           maxlength="150" autocomplete="name" required>
                                </label>
                            </p>

                            <p>
                                <label>
                                    Phone
                                    <input type="tel" name="customer_phone"
                                           maxlength="16" autocomplete="tel" required>
                                </label>
                            </p>

                            <button type="submit">Place order</button>
                        </form>
                    </li>
                @endforeach
            </ul>

            {{ $items->links() }}
        @endif
    </main>
</body>
</html>