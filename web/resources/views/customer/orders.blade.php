@extends('layouts.storefront', ['title' => 'My orders'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="orders-title">
        <p class="eyebrow"><span class="eyebrow-number">04</span> Your order history</p>
        <div class="store-intro__row">
            <div>
                <h1 id="orders-title">My <em>orders.</em></h1>
                <p class="store-intro__copy">See what you ordered, what it cost, and its current status.</p>
            </div>
            <a class="store-text-link" href="{{ route('customer.profile') }}">Back to your profile <span aria-hidden="true">↗</span></a>
        </div>
    </section>

    @if ($orders->isEmpty())
        <section class="store-empty reveal">
            <span class="store-empty__mark" aria-hidden="true">✳</span>
            <h2>No orders just yet.</h2>
            <p>Your submitted orders will appear here.</p>
            <a class="store-button store-button--dark" href="{{ route('catalog.index') }}">Browse the menu <span aria-hidden="true">↗</span></a>
        </section>
    @else
        <section class="customer-order-list reveal" aria-label="Your orders">
            @foreach ($orders as $order)
                <article class="customer-order-card">
                    <header class="customer-order-card__heading">
                        <div>
                            <h2>{{ $order->number }}</h2>
                            <p>{{ ucfirst(strtolower($order->order_type ?? 'STANDARD')) }} order</p>
                            <time datetime="{{ \Illuminate\Support\Carbon::parse($order->submitted_at)->toIso8601String() }}">
                                {{ \Illuminate\Support\Carbon::parse($order->submitted_at)->format('M j, Y · g:i a') }}
                            </time>
                        </div>
                        <span class="customer-order-card__status" data-status="{{ strtolower($order->status) }}">
                            {{ $order->procurement_progress ?? ucfirst(strtolower($order->status)) }}
                        </span>
                    </header>
                    @include('shared.order-fulfilment', ['order' => $order])

                    @if ($order->items->isEmpty())
                        <p>Item details are unavailable for this order.</p>
                    @else
                        <ul class="customer-order-card__items">
                            @foreach ($order->items as $item)
                                <li>
                                    <div>
                                        <strong>{{ $item->product_name ?? 'Bakery item' }}</strong>
                                        @if ($item->weight_grams !== null)
                                            <span> · {{ rtrim(rtrim(number_format((float) $item->weight_grams, 3, '.', ''), '0'), '.') }} g</span>
                                        @endif
                                        <small>{{ $item->quantity_ordered }} × Rs. {{ number_format((float) $item->selling_unit_price, 2) }}</small>
                                        @if (isset($item->packaging_name))
                                            <small>{{ $item->packaging_name }} · {{ $item->packaging_boxes }} {{ Str::plural('box', $item->packaging_boxes) }} · Rs. {{ number_format($item->packaging_charge_minor / 100, 2) }}</small>
                                        @endif
                                    </div>
                                    <span>Rs. {{ number_format((float) $item->line_total, 2) }}</span>
                                </li>
                            @endforeach
                        </ul>
                        @if (isset($order->packaging_total_minor))
                            <p>Products Rs. {{ number_format($order->product_subtotal_minor / 100, 2) }} · Packaging Rs. {{ number_format($order->packaging_total_minor / 100, 2) }}</p>
                        @endif
                        <p class="customer-order-card__total">
                            <span>Order total</span>
                            <strong>Rs. {{ number_format($order->total, 2) }}</strong>
                        </p>
                    @endif
                </article>
            @endforeach
            @if ($orders->hasPages())
                <div class="store-pagination">{{ $orders->links() }}</div>
            @endif
        </section>
    @endif
@endsection
