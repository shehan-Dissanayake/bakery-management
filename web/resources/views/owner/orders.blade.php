@extends('layouts.internal')

@section('title', 'Customer orders')
@section('page-eyebrow', 'Owner workspace')
@section('page-title', 'Customer orders')
@section('page-description', 'Review submitted storefront orders and follow their current status.')

@section('content')
    <section class="portal-panel" aria-labelledby="orders-title">
        <div class="portal-panel__heading">
            <div>
                <h2 id="orders-title">Recent orders</h2>
                <p>Order details and fulfillment remain managed through the existing order workflow.</p>
            </div>
        </div>

        @if ($orders->isEmpty())
            <div class="portal-empty-state">
                <strong>No customer orders yet</strong>
                <p>Submitted storefront orders will appear here.</p>
            </div>
        @else
            <div class="portal-table-wrap">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th scope="col">Reference</th>
                            <th scope="col">Status</th>
                            <th scope="col">Submitted at</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td>
                                    <a class="portal-link" href="{{ route('owner.orders.show', ['order_reference' => $order->order_reference]) }}">
                                        {{ $order->order_reference }}
                                    </a>
                                </td>
                                <td><span class="portal-status">{{ $order->status }}</span></td>
                                <td>{{ $order->submitted_at }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="portal-pagination">{{ $orders->links() }}</div>
        @endif
    </section>
@endsection
