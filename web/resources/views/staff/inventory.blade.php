@extends('layouts.internal')

@section('title', $outlet->outlet_name.' inventory')
@section('page-eyebrow', 'Outlet staff workspace')
@section('page-title', $outlet->outlet_name.' inventory')
@section('page-description', 'View and adjust batches at your assigned outlet.')

@section('content')
    <div class="portal-stack">
        <section class="portal-outlet-banner" aria-label="Assigned outlet">
            <div>
                <span class="portal-outlet-banner__label">Assigned outlet</span>
                <strong>{{ $outlet->outlet_name }}</strong>
            </div>
            <p class="portal-outlet-banner__note">Purchasing is managed by the owner.</p>
        </section>

        @if ($inventoryByOutlet->isEmpty())
            <section class="portal-panel">
                <div class="portal-empty-state">
                    <strong>No inventory batches found</strong>
                    <p>There is no current inventory information for this outlet.</p>
                </div>
            </section>
        @else
            @foreach ($inventoryByOutlet as $outletInventory)
                @foreach ($outletInventory->variants as $variantIndex => $variant)
                    <section class="portal-panel" aria-labelledby="variant-{{ $loop->parent->index }}-{{ $variantIndex }}">
                        <div class="portal-panel__heading">
                            <div>
                                <h2 id="variant-{{ $loop->parent->index }}-{{ $variantIndex }}">{{ $variant->product_name }} — {{ $variant->weight_grams }} g</h2>
                                <p>Current quantity overview and batch breakdown.</p>
                            </div>
                        </div>

                        <div class="portal-inventory-grid" aria-label="Current quantities">
                            <div class="portal-inventory-metric">
                                <span>On hand</span>
                                <strong>{{ $variant->on_hand_quantity }}</strong>
                            </div>
                            <div class="portal-inventory-metric portal-inventory-metric--reserved">
                                <span>Reserved</span>
                                <strong>{{ $variant->active_reserved_quantity }}</strong>
                            </div>
                            <div class="portal-inventory-metric portal-inventory-metric--available">
                                <span>Available to sell</span>
                                <strong>{{ $variant->available_quantity }}</strong>
                            </div>
                        </div>

                        @if ($variant->batches->isEmpty())
                            <div class="portal-empty-state">
                                <strong>No batches listed</strong>
                                <p>There are no batch details for this product variant.</p>
                            </div>
                        @else
                            <div class="portal-table-wrap">
                                <table class="portal-table">
                                    <thead>
                                        <tr>
                                            <th scope="col">Batch ID</th>
                                            <th scope="col">Expiry date</th>
                                            <th scope="col">On hand</th>
                                            <th scope="col">Reserved</th>
                                            <th scope="col">Available</th>
                                            <th scope="col">Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($variant->batches as $batch)
                                            <tr>
                                                <td>{{ $batch->batch_id }}</td>
                                                <td>{{ $batch->expiry_date }}</td>
                                                <td>{{ $batch->on_hand_quantity }}</td>
                                                <td>{{ $batch->active_reserved_quantity }}</td>
                                                <td><strong>{{ $batch->available_quantity }}</strong></td>
                                                <td>
                                                    @if ($batch->outlet_is_active)
                                                        <a href="{{ route('inventory.adjustment.show', $batch->batch_id) }}">Adjust stock</a>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>
                @endforeach
            @endforeach
        @endif
    </div>
@endsection
