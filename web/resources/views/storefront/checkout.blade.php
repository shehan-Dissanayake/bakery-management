@extends('layouts.storefront', ['title' => 'Checkout'])

@section('content')
    <section class="store-intro checkout-intro" aria-labelledby="checkout-title">
        <div class="store-intro__row">
            <div>
                <h1 id="checkout-title">Your <em>checkout.</em></h1>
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
        <section class="checkout-layout" aria-label="Checkout and order summary">
            <div class="checkout-panel">
                <h2>Contact details</h2>
                <p class="checkout-panel__note">The bakery will review your order after you submit it.</p>
                @if ($customerProfile && $allAvailable)
                    <form id="checkout-order" class="checkout-form" method="POST" action="{{ route('catalog.checkout.store') }}" data-packaging-checkout>
                        @csrf
                        <input type="hidden" name="submission_key" value="{{ $submissionKey }}">
                        <input type="hidden" name="cart_id" value="{{ $cartId }}">
                        <input type="hidden" name="review_token" value="{{ $reviewToken }}">
                        <input type="hidden" name="packaging_preview" value="{{ implode('|', array_column($selectedPackaging, 'token')) }}">
                        <div class="checkout-customer">
                            <strong>{{ $customerProfile->name }}</strong>
                            <span>{{ $customerProfile->phone }}</span>
                            <a class="store-text-link" href="{{ route('customer.profile') }}">Edit profile <span aria-hidden="true">↗</span></a>
                        </div>
                        @if (session('packaging_notice'))
                            <p role="status">{{ session('packaging_notice') }}</p>
                        @endif
                        <fieldset class="checkout-order-types checkout-order-types--type">
                            <legend>Order type</legend>
                            @foreach (\App\Support\OnlineOrderType::cases() as $type)
                                <label class="checkout-choice">
                                    <input type="radio" name="order_type" value="{{ $type->value }}" required @checked(old('order_type') === $type->value)>
                                    <span class="checkout-choice__icon" aria-hidden="true">{{ match ($type->value) { 'STANDARD' => '◈', 'BULK' => '▦', 'EVENT' => '✦' } }}</span>
                                    <span><strong>{{ $type->name }} order</strong><small>{{ $type->description() }}</small></span>
                                </label>
                            @endforeach
                        </fieldset>
                        <div class="checkout-packaging">
                            <h3>Packaging by item</h3>
                            <div data-apply-packaging hidden>
                                <label for="apply-packaging">Apply to eligible items</label>
                                <select id="apply-packaging">
                                    <option value="">Select packaging</option>
                                    @foreach (collect($packagingOptions)->flatMap(fn ($options) => array_values($options))->unique('id') as $option)
                                        <option value="{{ $option['id'] }}">{{ $option['name'] }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @foreach ($lines as $line)
                                @php($selected = $selectedPackaging[$line['variant_id']])
                                @php($boxes = intdiv($line['quantity'] + $selected['capacity'] - 1, $selected['capacity']))
                                <article class="checkout-product" data-packaging-line data-variant="{{ $line['variant_id'] }}" data-unit-price="{{ $line['unit_price'] }}">
                                    <header class="checkout-product__heading">
                                        <img src="{{ asset(\App\Support\MenuPhoto::pathFor($line['name'])) }}" width="72" height="72" alt="" loading="lazy">
                                        <div><h4>{{ $line['name'] }}</h4><small>{{ $line['weight'] }} g · Rs. {{ number_format((float) $line['unit_price'], 2) }} each</small></div>
                                    </header>
                                    <label for="checkout-quantity-{{ $line['variant_id'] }}">Quantity for {{ $line['name'] }} · {{ $line['weight'] }} g</label>
                                    <div class="checkout-quantity">
                                        <button type="button" data-quantity-step="-1" aria-label="Decrease quantity for {{ $line['name'] }} {{ $line['weight'] }} grams" hidden>−</button>
                                        <input id="checkout-quantity-{{ $line['variant_id'] }}" name="checkout_lines[{{ $line['variant_id'] }}]"
                                               data-checkout-quantity type="number" min="1" max="100" value="{{ $line['quantity'] }}" required>
                                        <button type="button" data-quantity-step="1" aria-label="Increase quantity for {{ $line['name'] }} {{ $line['weight'] }} grams" hidden>+</button>
                                    </div>
                                    <fieldset class="checkout-order-types">
                                        <legend>Packaging for {{ $line['name'] }} · {{ $line['weight'] }} g</legend>
                                        @foreach ($packagingOptions[$line['variant_id']] as $option)
                                            <label class="checkout-choice">
                                                <input type="radio" name="packaging[{{ $line['variant_id'] }}]"
                                                       value="{{ $option['token'] }}" data-option="{{ $option['id'] }}"
                                                       data-kind="{{ $option['kind'] }}" data-name="{{ $option['name'] }}"
                                                       data-price="{{ $option['price'] }}" data-capacity="{{ $option['capacity'] }}"
                                                       @checked($selected['id'] === $option['id']) required>
                                                <span class="checkout-choice__icon" aria-hidden="true">{{ match ($option['kind']) { 'STANDARD' => '◈', 'INDIVIDUAL' => '□', 'BULK' => '▦' } }}</span>
                                                <span>
                                                    <strong>{{ $option['name'] }}{{ $option['kind'] === 'STANDARD' ? ' — Free' : '' }}</strong>
                                                    <small>{{ match ($option['kind']) { 'STANDARD' => 'Ordinary bakery packaging', 'INDIVIDUAL' => 'Each item is packed in a separate box.', 'BULK' => 'Multiple items packed together in a large box.' } }}
                                                        @if ($option['kind'] !== 'STANDARD') · {{ $option['capacity'] }} per box · Rs. {{ number_format($option['price'] / 100, 2) }} per box @endif
                                                    </small>
                                                </span>
                                            </label>
                                        @endforeach
                                    </fieldset>
                                    @if (count($packagingOptions[$line['variant_id']]) === 1)
                                        <small>Only Standard packaging is available for this size.</small>
                                    @endif
                                    <p class="checkout-product__charge" data-packaging-charge @if ($selected['kind'] === 'STANDARD') hidden @endif>@if ($selected['kind'] !== 'STANDARD'){{ $boxes }} {{ Str::plural('box', $boxes) }} · Rs. {{ number_format($boxes * $selected['price'] / 100, 2) }}@endif</p>
                                </article>
                            @endforeach
                        </div>
                        @include('storefront.checkout-fulfilment')
                        <noscript>
                            <button class="store-button store-button--outline" type="submit" name="intent" value="review">Review total</button>
                        </noscript>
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
                <h2 id="checkout-summary-title">Order summary</h2>
                <p data-summary-type>{{ ucfirst(strtolower(old('order_type', ''))) ?: 'Choose an order type' }}</p>
                <ul class="checkout-summary__lines">
                    @foreach ($lines as $line)
                        <li>
                            <div>
                                <strong>{{ $line['name'] }}</strong>
                                <span>@if ($line['weight'] !== null){{ $line['weight'] }} g · @endif Qty <span data-summary-quantity="{{ $line['variant_id'] }}">{{ $line['quantity'] }}</span></span>
                                @if (isset($selectedPackaging[$line['variant_id']]))
                                    @php($choice = $selectedPackaging[$line['variant_id']])
                                    @php($count = intdiv($line['quantity'] + $choice['capacity'] - 1, $choice['capacity']))
                                    <span class="checkout-summary__packaging" data-summary-packaging="{{ $line['variant_id'] }}">
                                        {{ $choice['name'] }} · {{ $choice['kind'] === 'STANDARD' ? 'Free' : $count.' '.Str::plural('box', $count).' · Rs. '.number_format($count * $choice['price'] / 100, 2) }}
                                    </span>
                                @endif
                            </div>
                            @if ($line['available'])
                                <span data-summary-product="{{ $line['variant_id'] }}">Rs. {{ $line['line_total'] }}</span>
                            @else
                                <span class="unavailable-label">Unavailable</span>
                            @endif
                        </li>
                    @endforeach
                </ul>
                <div class="checkout-summary__total">
                    <span>Product subtotal</span>
                    <strong data-product-subtotal>Rs. {{ $cartTotal }}</strong>
                </div>
                <div class="checkout-summary__total">
                    <span>Packaging charges</span>
                    <strong data-packaging-total>Rs. {{ number_format($packagingTotalMinor / 100, 2) }}</strong>
                </div>
                @if ($customerProfile && $allAvailable)
                    <p data-summary-fulfilment>
                        @if (old('fulfilment_method'))
                            {{ old('fulfilment_method') === 'DELIVERY' ? 'Delivery' : 'Outlet pickup' }}
                            @if ($selectedOutlet = $fulfilmentOutlets->firstWhere('outlet_id', old('outlet_id'))) · {{ $selectedOutlet->outlet_name }} @endif
                            @if (old('requested_fulfilment_date')) · {{ old('requested_fulfilment_date') }} @endif
                            @if (old('fulfilment_method') === 'DELIVERY' && ($selectedDelivery = $deliveryMethods->firstWhere('id', old('delivery_method_id')))) · {{ $selectedDelivery->name }} @endif
                        @else
                            Choose pickup or delivery
                        @endif
                    </p>
                    <div class="checkout-summary__total">
                        <span>Delivery charge</span>
                        <strong data-summary-delivery>Rs. {{ number_format($displayDeliveryCharge / 100, 2) }}</strong>
                    </div>
                @endif
                <div class="checkout-summary__total checkout-summary__grand">
                    <span>Grand total</span>
                    <strong data-order-grand-total aria-live="polite">Rs. {{ number_format(($productSubtotalMinor + $packagingTotalMinor + $displayDeliveryCharge) / 100, 2) }}</strong>
                </div>
                @if ($customerProfile && $allAvailable)
                    <button class="store-button store-button--dark store-button--wide" form="checkout-order" type="submit" name="intent" value="place"
                            data-place-order @if (! session('packaging_reviewed')) hidden @endif>
                        Place order <span aria-hidden="true">↗</span>
                    </button>
                @endif
                <p class="cart-summary__note">The server recalculates prices and availability when you place your order.</p>
            </aside>
        </section>
    @endif
@endsection
