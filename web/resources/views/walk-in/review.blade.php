@extends('layouts.internal')

@section('title', 'Review walk-in sale')
@section('page-eyebrow', 'Counter sales')
@section('page-title', 'Review sale')
@section('page-description', 'Confirm the server-calculated total, customer, outlet, and dine-in details before recording.')

@section('content')
    <div class="portal-stack">
        <section class="portal-panel" aria-labelledby="sale-summary-title">
            <div class="portal-panel__heading">
                <div>
                    <h2 id="sale-summary-title">Sale summary</h2>
                    <p>Prices and quantities are checked again when the sale is recorded.</p>
                </div>
            </div>

            <dl class="walk-in-summary-grid">
                <div>
                    <dt>Outlet</dt>
                    <dd>{{ $outlet->outlet_name }}</dd>
                </div>
                <div>
                    <dt>Sale type</dt>
                    <dd>{{ $review['order_type'] === 'DINE_IN' ? 'Dine-in' : 'Takeaway' }}</dd>
                </div>
                @if ($booking)
                    <div>
                        <dt>Visit</dt>
                        <dd>
                            {{ $booking->table_label ?? 'Table unavailable' }} · {{ $booking->party_size }} guests
                        </dd>
                    </div>
                @elseif ($review['order_type'] === 'DINE_IN')
                    <div>
                        <dt>Table</dt>
                        <dd>Table selection will be rechecked before recording · {{ $review['party_size'] }} guests</dd>
                    </div>
                @endif
                @if ($customer)
                    <div>
                        <dt>Customer</dt>
                        <dd>{{ $customer->name }} · {{ $customer->phone }}</dd>
                    </div>
                @elseif ($review['lookup'])
                    <div>
                        <dt>Customer</dt>
                        <dd>
                            {{ $review['lookup']['new_customer_name'] ?? $review['lookup']['normalized_phone'] }}
                            · {{ $review['lookup']['normalized_phone'] }}
                        </dd>
                    </div>
                @elseif ($booking)
                    <div>
                        <dt>Customer</dt>
                        <dd>
                            {{ $booking->customer_name ?? 'Customer' }}
                            @if ($booking->customer_phone)
                                · {{ $booking->customer_phone }}
                            @endif
                        </dd>
                    </div>
                @endif
            </dl>

            <div class="portal-table-wrap">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th scope="col">Product</th>
                            <th scope="col">Weight</th>
                            <th scope="col">Quantity</th>
                            <th scope="col">Unit price</th>
                            <th scope="col">Line total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td><strong>{{ $line['product_name'] }}</strong></td>
                                <td>{{ $line['weight_grams'] }} g</td>
                                <td>{{ $line['quantity'] }}</td>
                                <td>Rs. {{ $line['formatted_unit_price'] }}</td>
                                <td>Rs. {{ $line['formatted_line_total'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="walk-in-total">
                <span>Server-calculated sale total</span>
                <strong>Rs. {{ $total }}</strong>
            </div>

            <div class="portal-form__actions">
                <form method="POST" action="{{ route('walk-in.checkout.complete', ['token' => $review['token']]) }}">
                    @csrf
                    <button class="portal-button" type="submit">Record sale</button>
                </form>
                <a class="portal-button portal-button--quiet"
                   href="{{ route('walk-in.checkout', array_filter([
                       'outlet_id' => $review['outlet_id'],
                       'booking_id' => $review['booking_id'],
                   ], static fn ($value) => $value !== null)) }}">
                    Edit checkout
                </a>
            </div>
        </section>
    </div>
@endsection
