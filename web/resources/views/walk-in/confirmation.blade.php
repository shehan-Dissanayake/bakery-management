@extends('layouts.internal')

@section('title', 'Walk-in sale recorded')
@section('page-eyebrow', 'Counter sales')
@section('page-title', 'Sale recorded')
@section('page-description', 'The sale and stock movements were saved together.')

@section('content')
    <div class="portal-stack">
        <section class="portal-panel" aria-labelledby="sale-confirmation-title">
            <div class="portal-panel__heading">
                <div>
                    <h2 id="sale-confirmation-title">Confirmation</h2>
                    <p class="portal-callout portal-callout--success" role="status">
                        Sale recorded successfully.
                    </p>
                </div>
                <span class="portal-status portal-status--active">{{ $saleNumber }}</span>
            </div>

            <dl class="walk-in-summary-grid">
                <div>
                    <dt>Sale number</dt>
                    <dd>{{ $saleNumber }}</dd>
                </div>
                <div>
                    <dt>Outlet</dt>
                    <dd>{{ $sale->outlet_name }}</dd>
                </div>
                <div>
                    <dt>Customer</dt>
                    <dd>{{ $sale->customer_name }} · {{ $sale->customer_phone }}</dd>
                </div>
                <div>
                    <dt>Sale status</dt>
                    <dd>Recorded</dd>
                </div>
                @if ($sale->dine_in_booking_id !== null)
                    <div>
                        <dt>Dine-in visit</dt>
                        <dd>
                            {{ $sale->table_label ?? 'Table unavailable' }} · {{ $sale->party_size }} guests
                            @if ($sale->booking_status === 'SEATED')
                                <span class="portal-status portal-status--occupied">Table remains occupied</span>
                            @else
                                <span>Visit status: {{ $sale->booking_status }}</span>
                            @endif
                        </dd>
                    </div>
                @else
                    <div>
                        <dt>Sale type</dt>
                        <dd>Takeaway</dd>
                    </div>
                @endif
                <div>
                    <dt>Recorded at</dt>
                    <dd>{{ $sale->sold_at }}</dd>
                </div>
            </dl>

            <div class="portal-table-wrap portal-space-top">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th scope="col">Product</th>
                            <th scope="col">Weight</th>
                            <th scope="col">Quantity</th>
                            <th scope="col">Saved unit price</th>
                            <th scope="col">Line total</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($lines as $line)
                            <tr>
                                <td><strong>{{ $line->product_name }}</strong></td>
                                <td>{{ $line->formatted_weight }} g</td>
                                <td>{{ $line->quantity_sold }}</td>
                                <td>Rs. {{ $line->formatted_unit_price }}</td>
                                <td>Rs. {{ $line->formatted_line_total }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="walk-in-total">
                <span>Sale total</span>
                <strong>Rs. {{ $total }}</strong>
            </div>

            <div class="portal-form__actions">
                <a class="portal-button" href="{{ route('walk-in.checkout', ['outlet_id' => $sale->outlet_is_active ? $sale->outlet_id : null]) }}">Start another sale</a>
                @if ($sale->dine_in_booking_id !== null && $sale->outlet_is_active)
                    <a class="portal-button portal-button--quiet" href="{{ route('walk-in.checkout', ['outlet_id' => $sale->outlet_id, 'section' => 'tables']) }}">View tables and visits</a>
                @endif
            </div>
        </section>
    </div>
@endsection
