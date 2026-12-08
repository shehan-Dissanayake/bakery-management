@extends('layouts.storefront', ['title' => 'My orders'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="orders-title">
        <p class="eyebrow"><span class="eyebrow-number">04</span> Your order history</p>
        <div class="store-intro__row">
            <div>
                <h1 id="orders-title">Made <em>for you.</em></h1>
                <p class="store-intro__copy">Orders linked to your customer profile.</p>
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
                    <div>
                        <p class="eyebrow">Order reference</p>
                        <h2>{{ $order->order_reference }}</h2>
                    </div>
                    <p class="customer-order-card__status">{{ str_replace('_', ' ', ucfirst(strtolower($order->status))) }}</p>
                    <time datetime="{{ \Illuminate\Support\Carbon::parse($order->submitted_at)->toIso8601String() }}">
                        {{ \Illuminate\Support\Carbon::parse($order->submitted_at)->format('M j, Y · g:i a') }}
                    </time>
                </article>
            @endforeach
            @if ($orders->hasPages())
                <div class="store-pagination">{{ $orders->links() }}</div>
            @endif
        </section>
    @endif
@endsection
