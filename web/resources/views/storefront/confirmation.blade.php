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
        <a class="store-button store-button--dark" href="{{ route('catalog.index') }}">Back to the menu <span aria-hidden="true">↗</span></a>
    </section>
@endsection
