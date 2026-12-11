@extends('layouts.storefront', ['title' => 'Order received'])

@section('content')
    <section class="confirmation-panel" aria-labelledby="confirmation-title">
        <h1 id="confirmation-title">Thank <em>you.</em></h1>
        <p class="confirmation-panel__copy">
            {{ $orderStatus === 'SUBMITTED' ? 'The bakery will review your order and confirm it separately.' : 'Here are your recorded order details.' }}
        </p>
        @if ($order)
            @php
                $products = $order->product_subtotal_minor ?? $orderLines->sum(fn ($line) => (int) round($line->selling_unit_price * 100) * $line->quantity_ordered);
                $packaging = $order->packaging_total_minor ?? 0;
                $delivery = $order->delivery_charge_minor ?? 0;
                $money = fn ($minor) => 'Rs. '.number_format($minor / 100, 2);
            @endphp
            <div class="confirmation-order">
                <section class="confirmation-section" aria-label="Order summary">
                    <dl class="order-fulfilment-info">
                        <div><dt>Order reference</dt><dd><strong>{{ $orderNumber }}</strong></dd></div>
                        <div><dt>Status</dt><dd>{{ ucfirst(strtolower(str_replace('_', ' ', $orderStatus))) }}</dd></div>
                        <div><dt>Order type</dt><dd>{{ ucfirst(strtolower($order->order_type ?? 'STANDARD')) }}</dd></div>
                    </dl>
                </section>
                <section class="confirmation-section">
                    <h2>Fulfilment details</h2>
                    @include('shared.order-fulfilment')
                </section>
                <section class="confirmation-section">
                    <h2>Products and packaging</h2>
                    <ul class="confirmation-items">
                        @foreach ($orderLines as $line)
                            @php($productTotal = (int) round($line->selling_unit_price * 100) * $line->quantity_ordered)
                            <li>
                                <h3>{{ $line->product_name }} · {{ $line->weight_grams + 0 }} g</h3>
                                <dl class="order-fulfilment-info">
                                    <div><dt>Quantity</dt><dd>{{ $line->quantity_ordered }}</dd></div>
                                    <div><dt>Unit price</dt><dd>{{ $money((int) round($line->selling_unit_price * 100)) }}</dd></div>
                                    <div><dt>Product subtotal</dt><dd>{{ $money($productTotal) }}</dd></div>
                                    @if (isset($line->packaging_name))
                                        <div><dt>Packaging</dt><dd>{{ $line->packaging_name }}@if ($line->packaging_boxes > 0) · {{ $line->packaging_boxes }} {{ Str::plural('box', $line->packaging_boxes) }}@endif</dd></div>
                                        <div><dt>Packaging charge</dt><dd>{{ $money($line->packaging_charge_minor) }}</dd></div>
                                    @endif
                                    <div><dt>Line total</dt><dd><strong>{{ $money($productTotal + ($line->packaging_charge_minor ?? 0)) }}</strong></dd></div>
                                </dl>
                            </li>
                        @endforeach
                    </ul>
                </section>
                <section class="confirmation-section">
                    <h2>Financial breakdown</h2>
                    <dl class="order-fulfilment-info">
                        <div><dt>Product subtotal</dt><dd>{{ $money($products) }}</dd></div>
                        <div><dt>Packaging charges</dt><dd>{{ $money($packaging) }}</dd></div>
                        <div><dt>Delivery charge</dt><dd>{{ $money($delivery) }}</dd></div>
                        <div><dt>Grand total</dt><dd><strong>{{ $money($order->grand_total_minor ?? $products) }}</strong></dd></div>
                    </dl>
                </section>
            </div>
        @endif
        <a class="store-button store-button--dark" href="{{ route('catalog.index') }}">Back to the menu <span aria-hidden="true">↗</span></a>
    </section>
@endsection
