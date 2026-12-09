@extends('layouts.internal')

@section('title', 'Outlet replenishment')
@section('page-title', 'Outlet replenishment')
@section('page-description', 'Record supplier purchases and receive stock into an outlet.')

@section('content')
    <div class="portal-stack">
        <div><a class="portal-button portal-button--quiet" href="{{ route('owner.inventory') }}">Back to outlet inventory</a></div>
        <section class="portal-panel" aria-labelledby="record-replenishment-title">
            <h2 id="record-replenishment-title">Buy stock for an outlet</h2>
            <p class="portal-panel__intro">Use this for general stock. For a purchase tied to a customer order, record it from that order.</p>

            @if ($outlets->isEmpty())
                <p>No active outlets are available.</p>
            @elseif ($variants->every(fn ($variant) => $variant->lowest_offers->isEmpty()))
                <p>No active variants have supplier offers.</p>
            @else
                <form class="portal-form portal-form--grid" method="POST" action="{{ route('owner.replenishment.store') }}">
                    @csrf

                    <fieldset class="portal-field--wide replenishment-picker">
                        <legend>Choose a product</legend>
                        <p id="replenishment-picker-help" class="portal-field__hint">Browse the list. Each choice shows the lowest available supplier price.</p>
                        <div class="replenishment-picker__list" role="region" aria-label="Available products"
                             aria-describedby="replenishment-picker-help" tabindex="0">
                            @foreach ($variants as $variant)
                                @foreach ($variant->lowest_offers as $offer)
                                    @php($selection = $variant->variant_id.':'.$offer->offer_id.':'.$offer->displayed_unit_cost)
                                    <label class="replenishment-picker__option">
                                        <input type="radio" name="purchase_selection" value="{{ $selection }}"
                                               @checked(old('purchase_selection') === $selection) required>
                                        <span>
                                            <strong>{{ $variant->product_name }} · {{ rtrim(rtrim(number_format((float) $variant->weight_grams, 3, '.', ''), '0'), '.') }} g</strong>
                                            <small>{{ $variant->sku }} · {{ $offer->supplier_name }}</small>
                                        </span>
                                        <span>Rs. {{ $offer->formatted_unit_cost }} / unit</span>
                                    </label>
                                @endforeach
                            @endforeach
                        </div>
                    </fieldset>

                    <div class="portal-field">
                        <label for="replenishment-outlet">Receiving outlet</label>
                        <select id="replenishment-outlet" name="outlet_id" required>
                            <option value="">Select an active outlet</option>
                            @foreach ($outlets as $outlet)
                                <option value="{{ $outlet->outlet_id }}" @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                    {{ $outlet->outlet_name }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="portal-field">
                        <label for="replenishment-quantity">Quantity</label>
                        <input id="replenishment-quantity" type="number" name="quantity" min="1" max="4294967295" value="{{ old('quantity') }}" required>
                    </div>

                    <div class="portal-form__actions portal-field--wide">
                        <button class="portal-button" type="submit">Record purchase</button>
                    </div>
                </form>
            @endif
        </section>

        <section class="portal-panel">
            <h2 id="replenishment-history">Replenishment purchases</h2>
            @if ($replenishments->isEmpty())
                <p>No purchases on this page.</p>
            @else
                <div class="portal-table-wrap" role="region" aria-label="Replenishment purchases" tabindex="0">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Purchase line</th>
                                <th scope="col">Variant</th>
                                <th scope="col">Supplier</th>
                                <th scope="col">Quantity</th>
                                <th scope="col">Agreed unit cost</th>
                                <th scope="col">Assigned outlet</th>
                                <th scope="col">Receipt</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($replenishments as $purchase)
                                <tr>
                                    <td>{{ $purchase->purchase_line_id }}</td>
                                    <td>{{ $purchase->product_name }} — {{ rtrim(rtrim(number_format((float) $purchase->weight_grams, 3, '.', ''), '0'), '.') }} g</td>
                                    <td>{{ $purchase->supplier_name }}</td>
                                    <td>{{ $purchase->quantity_ordered }}</td>
                                    <td>Rs. {{ $purchase->formatted_unit_cost }}</td>
                                    <td>{{ $purchase->outlet_name ?? 'Not assigned' }}</td>
                                    <td>
                                        @if ($purchase->batch_id !== null)
                                            Batch {{ $purchase->batch_id }} received: {{ $purchase->quantity_received }}
                                            units; expiry {{ $purchase->expiry_date }}
                                        @elseif ($purchase->receiving_outlet_id === null)
                                            Assign an outlet before receiving this purchase.
                                        @elseif (! $purchase->outlet_is_active)
                                            The assigned outlet is inactive. Reactivate it before receiving stock.
                                        @else
                                            <form method="POST" action="{{ route('owner.replenishment.receive', ['purchase_line_id' => $purchase->purchase_line_id]) }}">
                                                @csrf
                                                <label class="portal-field">
                                                    Batch expiry date
                                                    <input type="date" name="expiry_date" value="{{ old('expiry_date') }}" required>
                                                </label>
                                                <button class="portal-button" type="submit">Receive full quantity</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            @if ($replenishments->hasPages() || $replenishments->currentPage() > 1)
                <nav class="portal-form__actions portal-space-top" aria-label="Replenishment history pages">
                    @if ($replenishments->previousPageUrl())
                        <a class="portal-button portal-button--quiet" href="{{ $replenishments->previousPageUrl() }}#replenishment-history">Previous page</a>
                    @endif
                    @if ($replenishments->nextPageUrl())
                        <a class="portal-button portal-button--quiet" href="{{ $replenishments->nextPageUrl() }}#replenishment-history">Next page</a>
                    @endif
                </nav>
            @endif
        </section>
    </div>
@endsection
