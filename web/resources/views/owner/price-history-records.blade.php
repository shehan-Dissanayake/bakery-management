<ul class="price-history-list">
    @foreach ($entries as $entry)
        @php
            $difference = $entry->previous_price === null ? null
                : \App\Support\PriceAmount::minor((string) $entry->new_price) - \App\Support\PriceAmount::minor((string) $entry->previous_price);
        @endphp
        <li class="procurement-card">
            <div class="procurement-card__heading">
                <div><strong>{{ $entry->product_name }} · {{ $entry->weight_grams + 0 }} g</strong>@if ($entry->supplier_name)<div>{{ $entry->supplier_name }}</div>@endif</div>
                <span class="procurement-badge">{{ $categories[$entry->category] }}</span>
            </div>
            <dl class="price-history-values">
                <div><dt>Effective time</dt><dd>{{ $localTime($entry->effective_at) }}</dd></div>
                <div><dt>{{ $entry->category === 'negotiated' ? 'Regular offer at review' : 'Previous price' }}</dt><dd>{{ $money($entry->previous_price) }}</dd></div>
                <div><dt>{{ $entry->category === 'negotiated' ? 'Agreed price' : 'New price' }}</dt><dd>{{ $money($entry->new_price) }}</dd></div>
                <div><dt>Difference</dt><dd>{{ $difference === null ? 'Unknown' : ($difference > 0 ? '+' : '').\App\Support\PriceAmount::display($difference) }}</dd></div>
                <div><dt>Recorded time</dt><dd>{{ $entry->recorded_at ? $localTime($entry->recorded_at) : 'Not recorded' }}</dd></div>
                <div><dt>Recorded by</dt><dd>{{ $entry->actor_email ?? 'Not recorded' }}</dd></div>
            </dl>
            @if ($entry->category === 'negotiated')
                <p>{{ \App\Support\OrderNumber::fromId($entry->order_id) }} · Assignment #{{ $entry->record_id }} · {{ str($entry->source)->replace('_', ' ')->lower() }}</p>
                <p>{{ $entry->note }}</p>
            @elseif ($entry->source === 'BASELINE')
                <p>Baseline captured when regular offer history was initialized.</p>
            @elseif ($entry->source === 'LOCAL_DEMO')
                <p>Local demonstration setup.</p>
            @endif
        </li>
    @endforeach
</ul>
