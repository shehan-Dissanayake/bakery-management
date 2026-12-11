@extends('layouts.storefront', ['title' => 'Order received'])

@section('content')
    <section class="confirmation-panel reveal" aria-labelledby="confirmation-title">
        <span class="confirmation-panel__mark" aria-hidden="true">✳</span>
        <p class="eyebrow">A little something is on its way</p>
        <h1 id="confirmation-title">Thank <em>you.</em></h1>
        @if ($orderStatus === 'SUBMITTED')
            <p class="confirmation-panel__copy">Your order has been submitted. The bakery team has not confirmed it yet and will review it next.</p>
        @else
            <p class="confirmation-panel__copy">Your order’s current status is <strong>{{ str($orderStatus)->replace('_', ' ')->lower() }}</strong>.</p>
        @endif
        <div class="confirmation-reference">
            <span>Order reference</span>
            <strong>{{ $orderReference }}</strong>
        </div>
        @if ($order)
            <div class="confirmation-order">
                <h2>{{ ucfirst(strtolower($order->order_type ?? 'STANDARD')) }} order</h2>
                @include('shared.order-fulfilment', ['order' => $order])
                <ul>
                    @foreach ($orderLines as $line)
                        <li>{{ $line->product_name }} · {{ $line->quantity_ordered }} × Rs. {{ number_format((float) $line->selling_unit_price, 2) }}
                            @if (isset($line->packaging_name))<br>{{ $line->packaging_name }} · Rs. {{ number_format($line->packaging_charge_minor / 100, 2) }}@endif
                        </li>
                    @endforeach
                </ul>
                @if (isset($order->grand_total_minor))
                    <p>Products Rs. {{ number_format($order->product_subtotal_minor / 100, 2) }} · Packaging Rs. {{ number_format($order->packaging_total_minor / 100, 2) }}</p>
                    <p><strong>Grand total Rs. {{ number_format($order->grand_total_minor / 100, 2) }}</strong></p>
                @endif
            </div>
        @endif
        <a class="store-button store-button--dark" href="{{ route('catalog.index') }}">Back to the menu <span aria-hidden="true">↗</span></a>
    </section>
@endsection
