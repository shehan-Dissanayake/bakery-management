<fieldset class="checkout-order-types">
    <legend>How would you like to receive your order?</legend>
    <label class="checkout-choice">
        <input type="radio" name="fulfilment_method" value="PICKUP" required @checked(old('fulfilment_method') === 'PICKUP')>
        <span class="checkout-choice__icon" aria-hidden="true">⌂</span>
        <span><strong>Outlet pickup</strong> · Free<small>Collect your order from an outlet on your requested date.</small></span>
    </label>
    <label class="checkout-choice">
        <input type="radio" name="fulfilment_method" value="DELIVERY" required
               @checked(old('fulfilment_method') === 'DELIVERY' && $deliveryMethods->isNotEmpty()) @disabled($deliveryMethods->isEmpty())>
        <span class="checkout-choice__icon" aria-hidden="true">▰</span>
        <span><strong>Delivery</strong><small>Choose a compatible method. The fixed fee applies once to the order.</small></span>
    </label>
    @if ($deliveryMethods->isEmpty())
        <p>No delivery method is available for every item in this cart. You can choose outlet pickup.</p>
    @endif
</fieldset>

<div class="checkout-fulfilment-fields">
    <label for="fulfilment-outlet" data-outlet-label>Pickup or dispatch outlet</label>
    <select id="fulfilment-outlet" name="outlet_id" required>
        <option value="">Select an active outlet</option>
        @foreach ($fulfilmentOutlets as $outlet)
            <option value="{{ $outlet->outlet_id }}" @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>{{ $outlet->outlet_name }}</option>
        @endforeach
    </select>
    @if ($fulfilmentOutlets->isEmpty())
        <p>No active outlets are accepting orders.</p>
    @endif
    <label for="requested-fulfilment-date">Requested date</label>
    <input id="requested-fulfilment-date" name="requested_fulfilment_date" type="date" value="{{ old('requested_fulfilment_date') }}"
           min="{{ $requestedDateMinimum }}" required aria-describedby="requested-date-note">
    <small id="requested-date-note">The bakery will confirm availability after reviewing your order.</small>
</div>

@if ($deliveryMethods->isNotEmpty())
    @php($reviewedMethod = $deliveryMethods->firstWhere('id', old('delivery_method_id')))
    <input type="hidden" name="delivery_preview" value="{{ $reviewedMethod ? $reviewedMethod->id.'.'.$reviewedMethod->quote : '' }}">
    <fieldset class="checkout-order-types checkout-fulfilment-fields" data-delivery-fields>
        <legend>Delivery address and method</legend>
        <label for="delivery-line1">Address line</label>
        <input id="delivery-line1" name="address[line1]" maxlength="200" autocomplete="address-line1" value="{{ old('address.line1') }}" data-delivery-required>
        <label for="delivery-line2">Second address line (optional)</label>
        <input id="delivery-line2" name="address[line2]" maxlength="200" autocomplete="address-line2" value="{{ old('address.line2') }}">
        <label for="delivery-city">Town or city</label>
        <input id="delivery-city" name="address[city]" maxlength="120" autocomplete="address-level2" value="{{ old('address.city') }}" data-delivery-required>
        <label for="delivery-postal">Postal code (optional)</label>
        <input id="delivery-postal" name="address[postal_code]" maxlength="16" autocomplete="postal-code" value="{{ old('address.postal_code') }}">
        <label for="delivery-instructions">Delivery instructions (optional)</label>
        <textarea id="delivery-instructions" name="address[instructions]" maxlength="500" rows="2">{{ old('address.instructions') }}</textarea>
        @foreach ($deliveryMethods as $method)
            <label class="checkout-choice">
                <input type="radio" name="delivery_choice" value="{{ $method->id.'.'.$method->quote }}" data-delivery-required
                       data-delivery-name="{{ $method->name }}" data-delivery-price="{{ $method->price_minor }}"
                       @checked((string) old('delivery_method_id') === (string) $method->id)>
                <span><strong>{{ $method->name }}</strong> · Rs. {{ number_format($method->price_minor / 100, 2) }} per order
                    @if ($method->description)<small>{{ $method->description }}</small>@endif
                </span>
            </label>
        @endforeach
    </fieldset>
@endif
