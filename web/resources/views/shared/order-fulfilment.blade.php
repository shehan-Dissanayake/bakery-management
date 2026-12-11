@if (isset($order->fulfilment_method))
    <dl class="order-fulfilment-info">
        <div><dt>Fulfilment</dt><dd>{{ $order->fulfilment_method === 'PICKUP' ? 'Outlet pickup' : 'Delivery' }}</dd></div>
        <div><dt>Requested date</dt><dd>{{ $order->requested_fulfilment_date }}</dd></div>
        <div><dt>Outlet</dt><dd>{{ $order->fulfilling_outlet_name ?? 'Outlet #'.$order->fulfilling_outlet_id }}</dd></div>
        @if ($order->fulfilment_method === 'DELIVERY')
            @php($address = json_decode($order->delivery_address ?? '{}', true))
            <div><dt>Delivery address</dt><dd>{{ implode(', ', array_filter(Arr::only($address, ['line1', 'line2', 'city', 'postal_code']), fn ($value) => $value !== null && $value !== '')) }}</dd></div>
            @if (isset($address['instructions']))
                <div><dt>Delivery instructions</dt><dd>{{ $address['instructions'] }}</dd></div>
            @endif
            <div><dt>Delivery method</dt><dd>{{ $order->delivery_method_name }}</dd></div>
        @endif
        <div><dt>Delivery charge</dt><dd>Rs. {{ number_format($order->delivery_charge_minor / 100, 2) }}</dd></div>
    </dl>
@else
    <p>Fulfilment details were not recorded for this order.</p>
@endif
