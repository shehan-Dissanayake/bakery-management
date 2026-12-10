@extends('layouts.internal')

@section('title', $staff ? $assignedOutlet.' inventory' : 'Outlet inventory')
@section('page-title', $staff ? $assignedOutlet.' inventory' : 'Outlet inventory')

@section('content')
    <div class="portal-stack">
        <section class="portal-panel">
            <div class="portal-panel__heading portal-inventory-heading">
                <div>
                    <h2>Stock by product</h2>
                    <p>Available stock excludes expired batches and active reservations.</p>
                </div>
                @unless ($staff)
                    <a class="portal-button" href="{{ route('owner.replenishment') }}">Outlet replenishment</a>
                @endunless
            </div>

            <form class="portal-form portal-form--grid" method="GET" action="{{ route($inventoryRoute) }}">
                <div class="portal-field">
                    <label for="inventory-search">Product name or SKU</label>
                    <input id="inventory-search" type="search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}">
                </div>
                @unless ($staff)
                    <div class="portal-field">
                        <label for="inventory-outlet">Outlet</label>
                        <select id="inventory-outlet" name="outlet_id">
                            <option value="">All outlets</option>
                            @foreach ($outlets as $outlet)
                                <option value="{{ $outlet->outlet_id }}" @selected((int) ($filters['outlet_id'] ?? 0) === (int) $outlet->outlet_id)>
                                    {{ $outlet->outlet_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                @endunless
                <div class="portal-form__actions portal-field--wide">
                    <button class="portal-button" type="submit">Search inventory</button>
                    @if (isset($filters['q']) || isset($filters['outlet_id']))
                        <a class="portal-button portal-button--quiet" href="{{ route($inventoryRoute) }}">Clear filters</a>
                    @endif
                </div>
            </form>
        </section>

        <section class="portal-panel" aria-label="Inventory results">
            @if ($items->isEmpty())
                <div class="portal-empty-state">
                    @if (isset($filters['q']))
                        <strong>No products match your search.</strong>
                    @elseif ($items->total() > 0)
                        <strong>No results on this page.</strong>
                    @else
                        <strong>No inventory batches found.</strong>
                        <p>Stock will appear here after it is received.</p>
                    @endif
                </div>
            @else
                <div class="portal-table-wrap">
                    <table class="portal-table portal-inventory-table">
                        <thead>
                            <tr>
                                <th scope="col">Product and outlet</th>
                                <th scope="col">On hand</th>
                                <th scope="col">Reserved</th>
                                <th scope="col">Available</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($items as $item)
                                <tr>
                                    <th scope="row">
                                        <strong>{{ $item->product_name }}</strong>
                                        <small>{{ number_format((float) $item->weight_grams, 3, '.', '') }} g · {{ $item->sku }}</small>
                                        <small>{{ $item->outlet_name }}</small>
                                        <a href="{{ route($inventoryRoute.'.batches', ['outlet' => $item->outlet_id, 'variant' => $item->variant_id] + $filters) }}">View batches</a>
                                    </th>
                                    <td>{{ $item->on_hand_quantity }}</td>
                                    <td>{{ $item->active_reserved_quantity }}</td>
                                    <td><strong>{{ $item->available_quantity }}</strong></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($items->hasPages())
                <div class="portal-pagination">{{ $items->links() }}</div>
            @endif
        </section>
    </div>
@endsection
