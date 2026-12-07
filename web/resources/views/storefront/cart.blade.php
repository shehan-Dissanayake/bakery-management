<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Your cart</title>
</head>
<body>
    <main>
        <h1>Your cart</h1>
        <p><a href="{{ route('catalog.index') }}">Continue shopping</a></p>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if (session('cart_notice'))
            <p role="alert">{{ session('cart_notice') }}</p>
        @endif

        @if (session('cart_review_changes'))
            <section role="alert">
                <h2>Review cart changes</h2>
                <p>A price or availability changed since you reviewed your cart. Check the current details before continuing.</p>
                <ul>
                    @foreach (session('cart_review_changes') as $change)
                        <li>
                            {{ $change['name'] }}:
                            @if ($change['unavailable'])
                                now unavailable; remove it from your cart to continue.
                            @else
                                previously Rs. {{ $change['previous_price'] }},
                                now Rs. {{ $change['current_price'] }}.
                            @endif
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        @if (session('cart_unavailable'))
            <p role="alert">
                These items are unavailable. Remove them before checkout:
                {{ implode(', ', session('cart_unavailable')) }}
            </p>
        @endif

        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if ($lines === [])
            <p>Your cart is empty.</p>
        @else
            <table>
                <thead>
                    <tr>
                        <th scope="col">Item</th>
                        <th scope="col">Quantity</th>
                        <th scope="col">Current price</th>
                        <th scope="col">Line total</th>
                        <th scope="col">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($lines as $line)
                        <tr>
                            <td>
                                {{ $line['name'] }}
                                @if ($line['weight'] !== null)
                                    — {{ $line['weight'] }} g
                                @endif
                            </td>
                            <td>{{ $line['quantity'] }}</td>
                            <td>
                                @if ($line['available'])
                                    Rs. {{ $line['unit_price'] }}
                                @else
                                    Unavailable
                                @endif
                            </td>
                            <td>
                                @if ($line['available'])
                                    Rs. {{ $line['line_total'] }}
                                @else
                                    —
                                @endif
                            </td>
                            <td>
                                <form method="POST"
                                      action="{{ route('catalog.cart.update', ['variant_id' => $line['variant_id']]) }}">
                                    @csrf
                                    <label>
                                        Quantity
                                        <input type="number" name="quantity" min="1" max="100"
                                               value="{{ $line['quantity'] }}" required>
                                    </label>
                                    <button type="submit">Update</button>
                                </form>
                                <form method="POST"
                                      action="{{ route('catalog.cart.remove', ['variant_id' => $line['variant_id']]) }}">
                                    @csrf
                                    <button type="submit">Remove</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="3" scope="row">Cart total at current prices</th>
                        <td>Rs. {{ $cartTotal }}</td>
                        <td></td>
                    </tr>
                </tfoot>
            </table>

            @if ($allAvailable)
                <section>
                    <h2>Checkout</h2>
                    <p>Submitting creates an order only. Inventory confirmation, payment, and delivery are handled separately.</p>
                    <form method="POST" action="{{ route('catalog.checkout.store') }}">
                        @csrf
                        <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                        <input type="hidden" name="cart_id" value="{{ $cartId }}">
                        <input type="hidden" name="review_token" value="{{ $reviewToken }}">
                        @foreach ($lines as $line)
                            <input type="hidden" name="checkout_lines[{{ $line['variant_id'] }}]"
                                   value="{{ $line['quantity'] }}">
                        @endforeach
                        <p>
                            <label for="customer-name">Name</label>
                            <input id="customer-name" type="text" name="customer_name"
                                   maxlength="150" autocomplete="name"
                                   value="{{ old('customer_name') }}" required>
                        </p>
                        <p>
                            <label for="customer-phone">Phone</label>
                            <input id="customer-phone" type="tel" name="customer_phone"
                                   maxlength="16" autocomplete="tel"
                                   value="{{ old('customer_phone') }}" required>
                        </p>
                        <button type="submit">Place order</button>
                    </form>
                </section>
            @else
                <p>Remove unavailable items before checkout.</p>
            @endif
        @endif
    </main>
</body>
</html>
