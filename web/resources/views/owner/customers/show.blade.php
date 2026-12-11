@extends('layouts.internal')

@section('title', $customer->name)
@section('page-title', $customer->name)

@section('content')
<div class="portal-stack">
    <div><a class="portal-button portal-button--quiet" href="{{ route('owner.customers') }}">Back to customers</a></div>
    <section class="portal-panel" aria-labelledby="customer-profile">
        <h2 id="customer-profile">Customer profile</h2>
        <form class="portal-form portal-form--grid" method="POST" action="{{ route('owner.customers.update', $customer) }}">
            @csrf
            @method('PATCH')
            <div class="portal-field">
                <label for="customer-name">Customer name</label>
                <input id="customer-name" name="name" value="{{ old('name', $customer->name) }}" maxlength="150" required>
            </div>
            <div class="portal-field">
                <label for="customer-phone">Phone</label>
                <input id="customer-phone" name="phone" type="tel" value="{{ old('phone', $customer->phone) }}" maxlength="32" required>
            </div>
            <div class="portal-form__actions portal-field--wide">
                <button type="submit" class="portal-button">Save profile</button>
            </div>
        </form>
    </section>

    <section class="portal-panel" aria-labelledby="customer-account">
        <h2 id="customer-account">Online account</h2>
        @if ($account)
            <p class="customer-account-email">{{ $account->email }} <span class="portal-status">{{ $account->is_active ? 'Active' : 'Inactive' }}</span></p>
            <form method="POST" action="{{ route('owner.customers.status', $customer) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_active" value="{{ $account->is_active ? 0 : 1 }}">
                <button type="submit" class="portal-button portal-button--quiet">{{ $account->is_active ? 'Deactivate login' : 'Reactivate login' }}</button>
            </form>
        @else
            <p>Walk-in-only profile</p>
        @endif
    </section>

    <section class="portal-panel" aria-labelledby="customer-orders">
        <h2 id="customer-orders">Website orders</h2>
        @if ($orders->isEmpty())
            <p>No website orders on this page.</p>
        @else
            <div class="portal-table-wrap" tabindex="0" role="region" aria-labelledby="customer-orders">
                <table class="portal-table">
                    <thead><tr><th scope="col">Order</th><th scope="col">Status</th><th scope="col">Submitted</th><th scope="col">Purchase recorded</th><th scope="col">Order total</th><th scope="col">Recorded purchase</th></tr></thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <th scope="row"><a href="{{ route('owner.orders.show', $order->order_reference) }}">{{ \App\Support\OrderNumber::fromId($order->order_id) }}</a></th>
                                <td>{{ ucfirst(strtolower($order->status)) }}</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($order->submitted_at)->toFormattedDateString() }}</td>
                                <td>{{ $order->purchased_at ? \Illuminate\Support\Carbon::parse($order->purchased_at)->toFormattedDateString() : '—' }}</td>
                                <td>{{ isset($order->grand_total_minor) ? 'Rs. '.number_format($order->grand_total_minor / 100, 2) : ($order->order_total === null ? '—' : 'Rs. '.number_format((float) $order->order_total, 2)) }}</td>
                                <td>
                                    @if ($order->status === 'FULFILLED' && ($order->pos_total ?? $order->order_total) !== null)
                                        Rs. {{ number_format((float) ($order->pos_total ?? $order->order_total) + (($order->packaging_total_minor ?? 0) + ($order->delivery_charge_minor ?? 0)) / 100, 2) }}
                                    @else
                                        —
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($orders->hasPages())<div class="portal-pagination">{{ $orders->links() }}</div>@endif
    </section>

    <section class="portal-panel" aria-labelledby="customer-sales">
        <h2 id="customer-sales">Walk-in purchases</h2>
        @if ($sales->isEmpty())
            <p>No walk-in purchases on this page.</p>
        @else
            <div class="portal-table-wrap" tabindex="0" role="region" aria-labelledby="customer-sales">
                <table class="portal-table">
                    <thead><tr><th scope="col">Sale</th><th scope="col">Type</th><th scope="col">Outlet</th><th scope="col">Recorded</th><th scope="col">Status</th><th scope="col">Total</th></tr></thead>
                    <tbody>
                        @foreach ($sales as $sale)
                            <tr>
                                <th scope="row"><a href="{{ route('walk-in.sales.show', $sale->sale_id) }}">SALE-{{ str_pad((string) $sale->sale_id, 5, '0', STR_PAD_LEFT) }}</a></th>
                                <td>{{ $sale->dine_in_booking_id ? 'Dine-in' : 'Takeaway' }}</td>
                                <td>{{ $sale->outlet_name }}</td>
                                <td>{{ \Illuminate\Support\Carbon::parse($sale->sold_at)->toFormattedDateString() }}</td>
                                <td>Recorded @if ($sale->visit_status)<br>Visit {{ strtolower($sale->visit_status) }}@endif</td>
                                <td>{{ $sale->sale_total === null ? '—' : 'Rs. '.number_format((float) $sale->sale_total, 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($sales->hasPages())<div class="portal-pagination">{{ $sales->links() }}</div>@endif
    </section>
</div>
@endsection
