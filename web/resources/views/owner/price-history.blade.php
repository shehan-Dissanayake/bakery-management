@extends('layouts.internal')

@section('title', 'Price history')
@section('page-title', 'Price history')

@section('content')
    @php
        $categories = ['retail' => 'Retail selling price', 'supplier' => 'Regular supplier offer', 'negotiated' => 'Negotiated procurement'];
        $money = fn ($price) => $price === null ? 'Unknown' : \App\Support\PriceAmount::display(\App\Support\PriceAmount::minor((string) $price));
        $localTime = fn ($date) => \Illuminate\Support\Carbon::parse($date, 'UTC')->timezone('Asia/Colombo')->format('j M Y, H:i:s.u');
    @endphp
    <div class="portal-stack">
        <section class="portal-panel">
            <form method="GET" action="{{ route('owner.price-history') }}" class="price-history-filters">
                <div class="portal-field"><label for="price-product">Product name</label><input id="price-product" name="product" value="{{ $filters['product'] ?? '' }}" maxlength="150"></div>
                <div class="portal-field">
                    <label for="price-variant">Exact variant</label>
                    <select id="price-variant" name="variant_id">
                        <option value="">All variants</option>
                        @foreach ($variants as $variant)
                            <option value="{{ $variant->variant_id }}" @selected(($filters['variant_id'] ?? null) == $variant->variant_id)>{{ $variant->name }} · {{ $variant->weight_grams + 0 }} g · {{ $variant->sku }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="portal-field">
                    <label for="price-supplier">Supplier</label>
                    <select id="price-supplier" name="supplier_id">
                        <option value="">All suppliers</option>
                        @foreach ($suppliers as $supplier)
                            <option value="{{ $supplier->supplier_id }}" @selected(($filters['supplier_id'] ?? null) == $supplier->supplier_id)>{{ $supplier->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="portal-field">
                    <label for="price-category">Price category</label>
                    <select id="price-category" name="category">
                        <option value="">All categories</option>
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['category'] ?? null) === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="portal-field"><label for="price-start">Start date</label><input id="price-start" name="start" type="date" value="{{ $filters['start'] ?? '' }}"></div>
                <div class="portal-field"><label for="price-end">End date</label><input id="price-end" name="end" type="date" value="{{ $filters['end'] ?? '' }}"></div>
                <div class="portal-form__actions price-history-filters__actions">
                    <button class="portal-button" name="view" value="timeline">Show price changes</button>
                    <button class="portal-button portal-button--quiet" name="view" value="daily">Show daily report</button>
                    <a class="portal-link" href="{{ route('owner.price-history') }}">Clear</a>
                </div>
            </form>
        </section>
        <section class="portal-panel portal-stack">
            <div>
                <h2>{{ $daily ? 'Daily price report' : 'Price changes' }}</h2>
                <p>Dates and times use Asia/Colombo. Retail and regular offer records show catalog prices. Negotiated records show agreed purchase prices.</p>
            </div>
            @if ($daily && $days === null)
                <p>Choose a price category and exact variant. For regular offers, choose the supplier as well.</p>
            @elseif ($daily)
                @forelse ($days as $day)
                    <article class="procurement-card">
                        <h3>{{ \Illuminate\Support\Carbon::parse($day['date'])->format('j M Y') }}</h3>
                        @if (($filters['category'] ?? '') !== 'negotiated')
                            <dl class="procurement-metrics">
                                <div><dt>Opening price</dt><dd>{{ $money($day['opening']) }}</dd></div>
                                <div><dt>Closing price</dt><dd>{{ $money($day['closing']) }}</dd></div>
                            </dl>
                        @endif
                        @if ($day['changes']->isNotEmpty())
                            @include('owner.price-history-records', ['entries' => $day['changes']])
                        @else
                            <p>No price changes recorded on this date.</p>
                        @endif
                    </article>
                @empty
                    <p>No dates on this page.</p>
                @endforelse
                {{ $days->links() }}
            @elseif ($records->isEmpty())
                <p>No price records match the selected filters.</p>
            @else
                @include('owner.price-history-records', ['entries' => $records])
                {{ $records->links() }}
            @endif
        </section>
    </div>
@endsection
