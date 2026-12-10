@extends('layouts.internal')

@section('title', 'Customer orders')
@section('page-eyebrow', $canManage ? 'Owner workspace' : 'Outlet staff workspace')
@section('page-title', 'Customer orders')
@section('page-description', $canManage ? 'Filter orders by status to see what needs attention.' : 'Review orders assigned to your outlet.')

@section('content')
    <section class="portal-panel" aria-labelledby="orders-title">
        <div class="portal-panel__heading">
            <div>
                <h2 id="orders-title">{{ $status === null ? 'All orders' : $statuses[$status].' orders' }}</h2>
            </div>
        </div>

        <nav class="portal-order-filters portal-space-bottom" aria-label="Filter orders by status">
            <a class="portal-button portal-button--quiet" href="{{ route($ordersRoute) }}"
               @if ($status === null) aria-current="true" @endif>
                All <span class="portal-order-filters__count">{{ $statusCounts->sum() }}</span>
            </a>
            @foreach ($statuses as $value => $label)
                <a class="portal-button portal-button--quiet" href="{{ route($ordersRoute, ['status' => $value]) }}"
                   @if ($status === $value) aria-current="true" @endif>
                    {{ $label }} <span class="portal-order-filters__count">{{ $statusCounts->get($value, 0) }}</span>
                </a>
            @endforeach
        </nav>

        @if ($orders->isEmpty())
            <div class="portal-empty-state">
                <strong>{{ $status === null ? 'No orders on this page' : 'No '.strtolower($statuses[$status]).' orders on this page' }}</strong>
            </div>
        @else
            <div class="portal-table-wrap">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th scope="col">Order number</th>
                            <th scope="col">Status</th>
                            <th scope="col">Submitted at</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td>
                                    <a class="portal-link" href="{{ route($ordersRoute.'.show', ['order_reference' => $order->order_reference]) }}">
                                        {{ $order->order_number }}
                                    </a>
                                </td>
                                <td><x-internal.order-status :status="$order->status" /></td>
                                <td>{{ substr($order->submitted_at, 0, 19) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

        @endif

        <div class="portal-pagination">{{ $orders->links() }}</div>
    </section>
@endsection
