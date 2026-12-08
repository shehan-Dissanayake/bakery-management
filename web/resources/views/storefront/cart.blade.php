@extends('layouts.storefront', ['title' => 'Your cart'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="cart-title">
        <p class="eyebrow"><span class="eyebrow-number">02</span> Your selection</p>
        <div class="store-intro__row">
            <div>
                <h1 id="cart-title">Your <em>cart.</em></h1>
                <p class="store-intro__copy">A little something good is almost yours.</p>
            </div>
            <a class="store-text-link" href="{{ route('catalog.index') }}">Continue shopping <span aria-hidden="true">↗</span></a>
        </div>
    </section>

    @if (session('cart_review_changes'))
        <section class="store-notice store-notice--alert reveal" role="alert" aria-labelledby="cart-review-title">
            <h2 id="cart-review-title">Review cart changes</h2>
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
        <p class="store-notice store-notice--alert" role="alert">
            These items are unavailable. Remove them before checkout:
            {{ implode(', ', session('cart_unavailable')) }}
        </p>
    @endif

    @if ($lines === [])
        <section class="store-empty reveal">
            <span class="store-empty__mark" aria-hidden="true">✳</span>
            <h2>Your cart is waiting for something warm.</h2>
            <p>Browse today’s selection and add a bakery favourite to get started.</p>
            <a class="store-button store-button--dark" href="{{ route('catalog.index') }}">Continue shopping <span aria-hidden="true">↗</span></a>
        </section>
    @else
        <section class="cart-layout reveal" aria-label="Cart items and total">
            <div class="cart-lines">
                @foreach ($lines as $line)
                    <article class="cart-line">
                        <div class="cart-line__description">
                            <span class="cart-line__number" aria-hidden="true">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                            <div>
                                <h2>{{ $line['name'] }}</h2>
                                @if ($line['weight'] !== null)
                                    <p>{{ $line['weight'] }} g</p>
                                @endif
                            </div>
                        </div>
                        <div class="cart-line__price">
                            <span>Unit price</span>
                            @if ($line['available'])
                                <strong>Rs. {{ $line['unit_price'] }}</strong>
                            @else
                                <strong class="unavailable-label">Unavailable</strong>
                            @endif
                        </div>
                        <div class="cart-line__quantity">
                            <form method="POST" action="{{ route('catalog.cart.update', ['variant_id' => $line['variant_id']]) }}">
                                @csrf
                                <label for="cart-quantity-{{ $line['variant_id'] }}">Quantity</label>
                                <div class="cart-line__quantity-controls">
                                    <input id="cart-quantity-{{ $line['variant_id'] }}" type="number" name="quantity"
                                           min="1" max="100" value="{{ $line['quantity'] }}" required>
                                    <button class="store-button store-button--small store-button--outline" type="submit">Update</button>
                                </div>
                            </form>
                        </div>
                        <div class="cart-line__total">
                            <span>Line total</span>
                            @if ($line['available'])
                                <strong>Rs. {{ $line['line_total'] }}</strong>
                            @else
                                <strong>—</strong>
                            @endif
                        </div>
                        <form class="cart-line__remove" method="POST"
                              action="{{ route('catalog.cart.remove', ['variant_id' => $line['variant_id']]) }}">
                            @csrf
                            <button class="store-text-link store-text-link--remove" type="submit">Remove <span aria-hidden="true">×</span></button>
                        </form>
                    </article>
                @endforeach
            </div>

            <aside class="cart-summary" aria-labelledby="cart-summary-title">
                <p class="eyebrow">The little details</p>
                <h2 id="cart-summary-title">Your total</h2>
                <p class="cart-summary__total">Rs. {{ $cartTotal }}</p>
                <p class="cart-summary__note">Calculated from current server prices. Final availability and pricing are checked again when you submit.</p>
                @if ($allAvailable)
                    <a class="store-button store-button--dark store-button--wide" href="{{ route('catalog.checkout') }}">
                        Continue to checkout <span aria-hidden="true">↗</span>
                    </a>
                @else
                    <p class="cart-summary__blocked">Remove unavailable items before checkout.</p>
                @endif
                <a class="store-text-link cart-summary__continue" href="{{ route('catalog.index') }}">Continue shopping</a>
            </aside>
        </section>
    @endif
@endsection
