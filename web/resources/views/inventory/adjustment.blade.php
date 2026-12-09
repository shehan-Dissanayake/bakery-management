@extends('layouts.internal')

@section('title', 'Adjust stock')
@section('page-title', 'Adjust stock')
@section('page-description', $stock->outlet_name.' · Batch '.$stock->batch_id)

@section('content')
    <div class="portal-stack">
        <p><a href="{{ route($inventoryRoute) }}">Back to inventory</a></p>
        <section class="portal-panel">
            <h2>Current balance</h2>
            <p>On hand: {{ $stock->quantity_remaining }} · Reserved: {{ $reserved }} · Received: {{ $stock->quantity_received }}</p>
            <p>Expiry date: {{ $stock->expiry_date }}</p>
            <form class="portal-form" method="POST" action="{{ route('inventory.adjustment.store', $stock->batch_id) }}">
                @csrf
                <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
                <label for="quantity-change">Quantity change</label>
                <input id="quantity-change" name="quantity_change" data-on-hand="{{ $stock->quantity_remaining }}" type="number" step="1" value="{{ old('quantity_change') }}" required>
                <p>Enter a negative number to remove stock or a positive number to restore stock up to the received quantity.</p>
                <output id="adjustment-preview" for="quantity-change" aria-live="polite" hidden></output>
                <label for="adjustment-reason">Reason</label>
                <textarea id="adjustment-reason" name="reason" maxlength="255" required>{{ old('reason') }}</textarea>
                <div><button class="portal-button portal-button--primary" type="submit">Save adjustment</button></div>
            </form>
        </section>

        <section class="portal-panel">
            <h2>Recent adjustments</h2>
            @forelse ($history as $entry)
                <p>{{ $entry->occurred_at }} · {{ $entry->email }} ·
                    {{ $entry->quantity_before }} → {{ $entry->quantity_after }} · {{ $entry->reason }}</p>
            @empty
                <p>No adjustments recorded for this batch.</p>
            @endforelse
        </section>
    </div>
    <script>
        const change = document.getElementById('quantity-change');
        const preview = document.getElementById('adjustment-preview');
        const updatePreview = () => {
            const delta = change.valueAsNumber;
            preview.hidden = !Number.isSafeInteger(delta) || delta === 0;
            preview.textContent = preview.hidden ? '' : 'Estimated on hand after adjustment: ' + (Number(change.dataset.onHand) + delta);
        };
        change.addEventListener('input', updatePreview);
        updatePreview();
    </script>
@endsection
