@extends('layouts.internal')

@section('title', 'Supplier purchase history')
@section('page-eyebrow', 'Supplier workspace')
@section('page-title', 'Purchase history')
@section('page-description', 'Purchases the bakery recorded with '.$supplier->name.'.')

@section('content')
    <section class="portal-panel">
        @if ($purchases->isEmpty())
            <h2>No purchases recorded on this page</h2>
        @else
            <div class="portal-table-wrap">
                <table class="portal-table">
                    <thead>
                        <tr>
                            <th scope="col">Purchase</th>
                            <th scope="col">Product</th>
                            <th scope="col">Receiving outlet</th>
                            <th scope="col">Ordered</th>
                            <th scope="col">Agreed unit cost</th>
                            <th scope="col">Received by bakery</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($purchases as $line)
                            <tr>
                                <th scope="row">#{{ $line->purchase_id }}<br><small>{{ substr($line->purchased_at, 0, 10) }}</small></th>
                                <td>{{ $line->product_name }} · {{ rtrim(rtrim(number_format((float) $line->weight_grams, 3, '.', ''), '0'), '.') }} g</td>
                                <td>{{ $line->outlet_name ?? 'Not assigned' }}</td>
                                <td>{{ $line->quantity_ordered }}</td>
                                <td>Rs. {{ number_format((float) $line->agreed_unit_cost, 2) }} @if ($line->pricing_method === 'NEGOTIATED')<br><small>Special agreed price</small>@endif</td>
                                <td>
                                    @if ($line->allocation_status === 'CANCELLED')
                                        Assignment cancelled
                                    @else
                                        {{ $line->quantity_received }} of {{ $line->quantity_ordered }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        @if ($purchases->hasPages() || $purchases->currentPage() > 1)
            <nav class="portal-form__actions" aria-label="Purchase history pages">
                @if ($purchases->previousPageUrl())
                    <a class="portal-button portal-button--quiet" href="{{ $purchases->previousPageUrl() }}">Previous page</a>
                @endif
                @if ($purchases->nextPageUrl())
                    <a class="portal-button portal-button--quiet" href="{{ $purchases->nextPageUrl() }}">Next page</a>
                @endif
            </nav>
        @endif
    </section>
@endsection
