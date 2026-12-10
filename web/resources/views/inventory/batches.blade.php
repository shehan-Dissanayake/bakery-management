@extends('layouts.internal')

@section('title', 'Inventory batches')
@section('page-title', 'Inventory batches')

@section('content')
    <section class="portal-panel">
        <div class="portal-panel__heading portal-inventory-heading">
            <div>
                <h2>{{ $item->product_name }} · {{ number_format((float) $item->weight_grams, 3, '.', '') }} g</h2>
                <p>{{ $item->sku }} · {{ $item->outlet_name }}</p>
            </div>
            <a class="portal-button portal-button--quiet" href="{{ route($inventoryRoute, $filters) }}">Back to inventory</a>
        </div>

        <div class="portal-table-wrap">
            <table class="portal-table portal-inventory-table">
                <thead>
                    <tr>
                        <th scope="col">Batch and expiry</th>
                        <th scope="col">On hand</th>
                        <th scope="col">Reserved</th>
                        <th scope="col">Available</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($batches as $batch)
                        <tr>
                            <th scope="row">
                                <strong>Batch #{{ $batch->batch_id }}</strong>
                                <small>Expiry {{ $batch->expiry_date }}</small>
                                @if ($batch->outlet_is_active)
                                    <a href="{{ route('inventory.adjustment.show', $batch->batch_id) }}">Adjust stock</a>
                                @endif
                            </th>
                            <td>{{ $batch->on_hand_quantity }}</td>
                            <td>{{ $batch->active_reserved_quantity }}</td>
                            <td><strong>{{ $batch->available_quantity }}</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
@endsection
