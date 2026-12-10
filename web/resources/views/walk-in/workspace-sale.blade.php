<section class="portal-panel" aria-labelledby="customer-title">
    <h2 id="customer-title">Customer</h2>
    @if ($booking)
        <p><strong>Dine-in visit</strong> · Table {{ $booking->table_label }} · {{ $booking->party_size }} guests</p>
    @endif

    @if ($lookup && $lookup['matched'])
        <p class="portal-callout portal-callout--success" role="status">
            <strong>{{ $lookup['name'] }}</strong> · {{ $lookup['phone'] }}
        </p>
    @endif

    @if (! $lookup)
        <form class="portal-form portal-form--grid" method="POST" action="{{ route('walk-in.checkout.lookup') }}">
            @csrf
            @include('walk-in.customer-context')
            <div class="portal-field">
                <label for="walk-in-phone">Customer phone</label>
                <input id="walk-in-phone" name="phone" type="tel" autocomplete="off" maxlength="32"
                       placeholder="07XXXXXXXX or +947XXXXXXXX" value="{{ old('phone') }}" required>
            </div>
            <div class="portal-form__actions"><button class="portal-button" type="submit">Look up customer</button></div>
        </form>
    @elseif (! $lookup['booking_linked'])
        <form class="portal-form" method="POST" action="{{ route('walk-in.checkout.customer') }}">
            @csrf
            @include('walk-in.customer-context')
            @if (! $lookup['matched'])
                <p>No customer matches this phone number.</p>
                <div class="portal-form portal-form--grid">
                    <div class="portal-field">
                        <label for="walk-in-name">Customer name</label>
                        <input id="walk-in-name" name="name" maxlength="150" value="{{ old('name') }}" required>
                    </div>
                    <div class="portal-field">
                        <label for="register-phone">Phone number</label>
                        <input id="register-phone" name="phone" type="tel" maxlength="32" value="{{ old('phone', $lookup['phone']) }}" required>
                    </div>
                </div>
            @endif
            <div class="portal-form__actions">
                @if (! $lookup['matched'])
                    <button class="portal-button" name="action" value="register" type="submit">Register and continue</button>
                @elseif (! $lookup['selected'])
                    <button class="portal-button" name="action" value="select" type="submit">Use this customer</button>
                @endif
                <button class="portal-button portal-button--quiet" name="action" value="change" type="submit" formnovalidate>Change customer</button>
            </div>
        </form>
    @endif
</section>

@if ($lookup['selected'] ?? false)
    <section class="portal-panel" aria-labelledby="sale-title">
        <h2 id="sale-title">{{ $booking ? 'Resume sale' : 'New sale' }}</h2>
        <form class="portal-form" method="POST" action="{{ route('walk-in.checkout.review.store') }}" data-walk-in-sale>
            @csrf
            <button type="submit" hidden>Review sale total</button>
            <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
            @if ($booking)
                <input type="hidden" name="booking_id" value="{{ $booking->booking_id }}">
                <input type="hidden" name="order_type" value="DINE_IN">
            @endif
            @unless ($booking)
                <fieldset class="walk-in-customer-choice">
                    <legend>Sale type</legend>
                    @php($orderType = old('order_type', $partySize ? 'DINE_IN' : 'TAKEAWAY'))
                    <label><input type="radio" name="order_type" value="TAKEAWAY" @checked($orderType === 'TAKEAWAY')> Takeaway</label>
                    <label><input type="radio" name="order_type" value="DINE_IN" @checked($orderType === 'DINE_IN')> Dine-in</label>
                </fieldset>
                <div class="portal-form" data-dine-in-controls>
                    <div class="portal-form portal-form--grid">
                        <div class="portal-field">
                            <label for="party-size">Number of guests</label>
                            <input id="party-size" name="party_size" type="number" min="1" max="65535" value="{{ old('party_size', $partySize) }}">
                        </div>
                        <div class="portal-field">
                            <label for="sale-table">Available table</label>
                            <select id="sale-table" name="dining_table_id">
                                <option value="">Select a table</option>
                                @foreach ($availableTables as $table)
                                    <option value="{{ $table->dining_table_id }}" data-seats="{{ $table->seating_capacity }}"
                                            @selected((string) old('dining_table_id') === (string) $table->dining_table_id)>
                                        {{ $table->table_label }} · {{ $table->seating_capacity }} seats
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <p data-no-table @if ($availableTables->isNotEmpty()) hidden @endif>No suitable table is available. Add the customer to the waiting list.</p>
                    <div class="portal-form__actions">
                        <button class="portal-button portal-button--quiet" type="submit" formaction="{{ route('walk-in.checkout.seat') }}" formnovalidate data-seat-now>Seat now</button>
                        <button class="portal-button portal-button--quiet" type="submit" formaction="{{ route('walk-in.checkout.waitlist') }}" formnovalidate>Add to waiting list</button>
                    </div>
                </div>
            @endunless

            @if ($catalogVariants->isEmpty())
                <p>No products have an active selling price.</p>
            @else
                @php($oldLines = collect(old('lines', []))->keyBy('variant_id'))
                <div class="portal-field">
                    <label for="walk-in-search">Find a product</label>
                    <input id="walk-in-search" type="search" placeholder="Search by product, SKU, or weight" data-product-search>
                </div>
                <p data-no-products hidden>No products match your search.</p>
                <div class="walk-in-product-grid walk-in-catalog" aria-label="Products">
                    @foreach ($catalogVariants as $index => $variant)
                        <article class="walk-in-product-card" data-sale-product data-keywords="{{ $variant->name }} {{ $variant->sku }} {{ $variant->formatted_weight }} g"
                                 data-unit-price="{{ $variant->unit_price_minor_units }}">
                            <h3>{{ $variant->name }}</h3>
                            <p class="walk-in-product-card__weight">{{ $variant->formatted_weight }} g · {{ $variant->sku }}</p>
                            <p class="walk-in-product-card__price">Rs. {{ $variant->formatted_unit_price }}</p>
                            <p class="walk-in-product-card__stock">{{ $variant->available_quantity }} unreserved units available</p>
                            @if ($variant->available_quantity > 0)
                                <input type="hidden" name="lines[{{ $index }}][variant_id]" value="{{ $variant->variant_id }}">
                                <div class="portal-field">
                                    <label for="quantity-{{ $variant->variant_id }}">Quantity</label>
                                    <input id="quantity-{{ $variant->variant_id }}" name="lines[{{ $index }}][quantity]"
                                           type="number" inputmode="numeric" min="0" max="{{ min(65535, $variant->available_quantity) }}"
                                           value="{{ $oldLines->get($variant->variant_id)['quantity'] ?? 0 }}" data-sale-quantity>
                                </div>
                            @endif
                        </article>
                    @endforeach
                </div>
                <div class="walk-in-total walk-in-review-bar">
                    <div>Sale total <strong><output data-sale-total aria-live="polite">Rs. 0.00</output></strong></div>
                    <button class="portal-button" type="submit">Review sale total</button>
                </div>
            @endif
        </form>
    </section>
@endif
