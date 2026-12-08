@extends('layouts.storefront', ['title' => 'Checkout'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="checkout-title">
        <p class="eyebrow"><span class="eyebrow-number">03</span> Nearly there</p>
        <div class="store-intro__row">
            <div>
                <h1 id="checkout-title">A few <em>details.</em></h1>
                <p class="store-intro__copy">We’ll send your order details to the bakery team.</p>
            </div>
            <a class="store-text-link" href="{{ route('catalog.cart') }}">Back to your cart <span aria-hidden="true">↗</span></a>
        </div>
    </section>

    @if ($lines === [])
        <section class="store-empty reveal">
            <span class="store-empty__mark" aria-hidden="true">✳</span>
            <h2>Your cart is empty.</h2>
            <p>Choose something from the menu before checking out.</p>
            <a class="store-button store-button--dark" href="{{ route('catalog.index') }}">Browse the menu <span aria-hidden="true">↗</span></a>
        </section>
    @else
        <section class="checkout-layout reveal" aria-label="Checkout and order summary">
            <div class="checkout-panel">
                <p class="eyebrow">Your details</p>
                <h2>Where should we reach you?</h2>
                <p class="checkout-panel__note">Submitting creates an order only. It is not yet confirmed; the bakery team will review it next.</p>
                @if ($customerProfile && $allAvailable)
                    <form class="checkout-form" method="POST" action="{{ route('catalog.checkout.store') }}">
                        @csrf
                        <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                        <input type="hidden" name="cart_id" value="{{ $cartId }}">
                        <input type="hidden" name="review_token" value="{{ $reviewToken }}">
                        @foreach ($lines as $line)
                            <input type="hidden" name="checkout_lines[{{ $line['variant_id'] }}]"
                                   value="{{ $line['quantity'] }}">
                        @endforeach
                        <div class="checkout-customer">
                            <strong>{{ $customerProfile->name }}</strong>
                            <span>{{ $customerProfile->phone }}</span>
                            <a class="store-text-link" href="{{ route('customer.profile') }}">Edit profile <span aria-hidden="true">↗</span></a>
                        </div>
                        <button class="store-button store-button--dark store-button--wide" type="submit">
                            Place order <span aria-hidden="true">↗</span>
                        </button>
                    </form>
                @elseif (! $customerProfile)
                    <div class="checkout-account-gate">
                        <p>Sign in or create a customer account to submit this order. Your cart will be waiting when you return.</p>
                        <a class="store-button store-button--dark" href="{{ route('customer.login') }}">Sign in <span aria-hidden="true">↗</span></a>
                        <a class="store-button store-button--outline" href="{{ route('customer.register') }}">Create account <span aria-hidden="true">↗</span></a>
                    </div>
                @else
                    <p class="cart-summary__blocked">Remove unavailable items from your cart before placing an order.</p>
                    <a class="store-button store-button--outline" href="{{ route('catalog.cart') }}">Review your cart</a>
                @endif
            </div>

            <aside class="checkout-summary" aria-labelledby="checkout-summary-title">
                <p class="eyebrow">A quick look</p>
                <h2 id="checkout-summary-title">Order summary</h2>
                <ul class="checkout-summary__lines">
                    @foreach ($lines as $line)
                        <li>
                            <div>
                                <strong>{{ $line['name'] }}</strong>
                                @if ($line['weight'] !== null)
                                    <span>{{ $line['weight'] }} g · Qty {{ $line['quantity'] }}</span>
                                @endif
                            </div>
                            @if ($line['available'])
                                <span>Rs. {{ $line['line_total'] }}</span>
                            @else
                                <span class="unavailable-label">Unavailable</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="checkout-summary__total">
                    <span>Order total</span>
                    <strong>Rs. {{ $cartTotal }}</strong>
                </div>
                <p class="cart-summary__note">The server recalculates prices and availability when you place your order.</p>
            </aside>
        </section>
    @endif
@endsection
