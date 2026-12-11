@php
    $options = $offers->get($line->variant_id, collect());
@endphp
<div class="portal-field">
    <label>Supplier offer
        <select name="offer" required>
            <option value="">Select a supplier</option>
            @foreach ($options as $offer)
                @continue($replacing && (int) $row->offer_id === (int) $offer->offer_id)
                @php($cost = app(\App\Services\SupplierProcurement::class)->cost((string) $offer->unit_cost))
                <option value="{{ $offer->offer_id }}:{{ $cost }}" @selected(isset($row) && $row->offer_id === $offer->offer_id && !$replacing)>
                    {{ $offer->name }} · Rs. {{ number_format($cost / 100, 2) }} per unit{{ $loop->first ? ' (lowest)' : '' }}
                </option>
            @endforeach
        </select>
    </label>
</div>
@if (!$replacing)
    <div class="portal-field">
        <label>Assigned quantity
            <input type="number" min="1" max="{{ $maximum }}" name="quantity" required value="{{ $row->quantity ?? '' }}" data-procurement-quantity>
            <small>Up to {{ $maximum }} units</small>
            <small aria-live="polite" data-quantity-feedback></small>
        </label>
    </div>
@endif
<div class="portal-field">
    <label>Supplier deadline
        <input type="date" name="required_on" min="{{ \App\Services\SupplierProcurement::today() }}" max="{{ $order->requested_fulfilment_date }}" required value="{{ $row->required_on ?? '' }}">
    </label>
</div>

<div class="portal-field">
    <label>Pricing method
        <select name="pricing_method">
            <option value="REGULAR">Regular supplier offer</option>
            <option value="NEGOTIATED" @selected(!$replacing && ($row->pricing_method ?? null) === 'NEGOTIATED')>Negotiated special price</option>
        </select>
    </label>
</div>
<div class="portal-field" data-negotiation-field>
    <label>Negotiated price per unit (Rs.)
        <input name="negotiated_unit_cost" inputmode="decimal" pattern="[0-9]{1,10}(\.[0-9]{1,2})?" maxlength="13" value="{{ !$replacing ? ($row->negotiated_unit_cost ?? '') : '' }}">
    </label>
</div>
<div class="portal-field" data-negotiation-field>
    <label>Negotiation note
        <input name="negotiation_note" maxlength="500" value="{{ !$replacing ? ($row->negotiation_note ?? '') : '' }}">
    </label>
</div>
<output class="procurement-price-preview" data-procurement-preview data-fixed-quantity="{{ $replacing ? $row->quantity : '' }}" aria-live="polite"></output>
