@extends('layouts.internal')

@section('title', 'Walk-in checkout')
@section('page-eyebrow', 'Counter sales')
@section('page-title', 'Walk-in checkout')
@section('page-description', 'Find the customer, select saleable products, and record a dine-in or takeaway sale.')

@section('content')
    @if ($selectedOutletId === null)
        <section class="portal-panel" aria-labelledby="outlet-title">
            <h2 id="outlet-title">Choose an outlet</h2>
            <form class="portal-form" method="GET" action="{{ route('walk-in.checkout') }}">
                <div class="portal-field">
                    <label for="outlet_id">Active outlet</label>
                    <select id="outlet_id" name="outlet_id" required>
                        <option value="">Select an outlet</option>
                        @foreach ($outlets as $outlet)
                            <option value="{{ $outlet->outlet_id }}">{{ $outlet->outlet_name }}</option>
                        @endforeach
                    </select>
                </div>
                <button class="portal-button" type="submit">Continue to checkout</button>
            </form>
        </section>
    @else
        <section class="portal-panel portal-space-bottom" aria-labelledby="customer-title">
            <div class="portal-panel__heading">
                <div>
                    <h2 id="customer-title">Customer and outlet</h2>
                    <p>Customer phone lookup is exact. A matching name is never overwritten.</p>
                </div>
            </div>
            <div class="portal-outlet-banner">
                <strong>Selected outlet</strong>
                <span>{{ $selectedOutletName }}</span>
            </div>

            @if ($booking)
                <div class="portal-callout portal-callout--success portal-space-top">
                    <strong>Dine-in visit:</strong>
                    Table {{ $booking->table_label ?? 'not available' }} · {{ $booking->party_size }} guests.
                    The table stays occupied until staff complete the visit.
                </div>
            @endif

            @if (! $lookup)
                <form class="portal-form portal-form--grid portal-space-top" method="POST" action="{{ route('walk-in.checkout.lookup') }}">
                    @csrf
                    <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                    @if ($booking)
                        <input type="hidden" name="booking_id" value="{{ $booking->booking_id }}">
                    @endif
                    <div class="portal-field">
                        <label for="walk_in_phone">Exact customer phone</label>
                        <input id="walk_in_phone" name="phone" type="tel" inputmode="tel" autocomplete="off"
                               maxlength="32" value="{{ old('phone') }}" required>
                        <small>Use 07XXXXXXXX or +947XXXXXXXX.</small>
                    </div>
                    <div class="portal-form__actions">
                        <button class="portal-button" type="submit">Look up customer</button>
                    </div>
                </form>
            @else
                <div class="portal-callout portal-space-top {{ $lookup['matched'] ? 'portal-callout--success' : 'portal-callout--warning' }}">
                    @if ($lookup['matched'])
                        Profile found: <strong>{{ $lookup['name'] }}</strong> · {{ $lookup['phone'] }}.
                        @if (! $lookup['booking_linked'])
                            Confirm the saved name before using this profile.
                        @endif
                    @else
                        No exact profile match for {{ $lookup['phone'] }}. Enter the customer's name below to create a profile.
                    @endif
                </div>
                <form class="portal-form portal-form--space-top" method="POST" action="{{ route('walk-in.checkout.lookup') }}">
                    @csrf
                    <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                    @if ($booking)
                        <input type="hidden" name="booking_id" value="{{ $booking->booking_id }}">
                    @endif
                    <div class="portal-field">
                        <label for="walk_in_phone_change">Search another phone</label>
                        <input id="walk_in_phone_change" name="phone" type="tel" inputmode="tel" autocomplete="off"
                               maxlength="32" value="{{ $lookup['phone'] }}" required>
                    </div>
                    <button class="portal-button portal-button--quiet" type="submit">Look up another customer</button>
                </form>
            @endif
        </section>

        @if ($lookup)
            <section class="portal-panel portal-space-bottom" aria-labelledby="items-title">
                <div class="portal-panel__heading">
                    <div>
                        <h2 id="items-title">Products and quantities</h2>
                        <p>Prices use the current retail catalog. Final stock is rechecked when the sale is recorded.</p>
                    </div>
                </div>

                @if ($catalogVariants->isEmpty())
                    <div class="portal-empty-state">
                        <strong>No saleable catalog variants</strong>
                        <p>There are no active products with a current retail price.</p>
                    </div>
                @else
                    @php($oldLinesByVariant = collect(old('lines', []))->keyBy('variant_id'))
                    <form class="portal-form" method="POST" action="{{ route('walk-in.checkout.review.store') }}">
                        @csrf
                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                        @if ($booking)
                            <input type="hidden" name="booking_id" value="{{ $booking->booking_id }}">
                            <input type="hidden" name="order_type" value="DINE_IN">
                        @else
                            <fieldset class="walk-in-customer-choice">
                                <legend class="portal-field__hint">Sale type</legend>
                                <label>
                                    <input type="radio" name="order_type" value="TAKEAWAY"
                                           @checked(old('order_type', 'TAKEAWAY') === 'TAKEAWAY')>
                                    Takeaway
                                </label>
                                <label>
                                    <input type="radio" name="order_type" value="DINE_IN"
                                           @checked(old('order_type') === 'DINE_IN')>
                                    Dine-in
                                </label>
                            </fieldset>
                            <div class="portal-form portal-form--grid">
                                <div class="portal-field">
                                    <label for="party_size">Number of guests (dine-in)</label>
                                    <input id="party_size" name="party_size" type="number" min="1" max="65535"
                                           value="{{ old('party_size') }}">
                                </div>
                                <div class="portal-field">
                                    <label for="dining_table_id">Available table (dine-in)</label>
                                    <select id="dining_table_id" name="dining_table_id">
                                        <option value="">Select a table</option>
                                        @foreach ($availableTables as $table)
                                            <option value="{{ $table->dining_table_id }}"
                                                @selected((string) old('dining_table_id') === (string) $table->dining_table_id)>
                                                {{ $table->table_label }} · {{ $table->seating_capacity }} seats
                                            </option>
                                        @endforeach
                                    </select>
                                    @if ($availableTables->isEmpty())
                                        <small>No tables are free now. You can add the customer to the waiting list below.</small>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if ($lookup['matched'] && ! $lookup['booking_linked'])
                            <div class="portal-field">
                                <label>
                                    <input type="checkbox" name="confirm_profile" value="1" required
                                           @checked(old('confirm_profile'))>
                                    Use {{ $lookup['name'] }}'s existing customer profile
                                </label>
                            </div>
                        @elseif (! $lookup['matched'])
                            <div class="portal-field">
                                <label for="new_customer_name">Customer name</label>
                                <input id="new_customer_name" name="new_customer_name" maxlength="150"
                                       value="{{ old('new_customer_name') }}" required>
                            </div>
                        @endif

                        <div class="walk-in-product-grid">
                            @foreach ($catalogVariants as $index => $variant)
                                <article class="walk-in-product-card">
                                    <div>
                                        <h3>{{ $variant->name }}</h3>
                                        <p class="walk-in-product-card__weight">{{ $variant->formatted_weight }} g</p>
                                    </div>
                                    <p class="walk-in-product-card__price">Rs. {{ $variant->formatted_unit_price }}</p>
                                    <p class="walk-in-product-card__stock">
                                        {{ $variant->available_quantity }} unreserved units available
                                    </p>
                                    <input type="hidden" name="lines[{{ $index }}][variant_id]" value="{{ $variant->variant_id }}">
                                    <div class="portal-field">
                                        <label for="quantity_{{ $variant->variant_id }}">Quantity</label>
                                        <input id="quantity_{{ $variant->variant_id }}" name="lines[{{ $index }}][quantity]"
                                               type="number" min="0" max="65535"
                                               value="{{ $oldLinesByVariant->get($variant->variant_id)['quantity'] ?? 0 }}">
                                    </div>
                                </article>
                            @endforeach
                        </div>
                        <div class="portal-form__actions">
                            <button class="portal-button" type="submit">Review sale total</button>
                        </div>
                    </form>
                @endif
            </section>

            @if (! $booking)
                <section class="portal-panel" aria-labelledby="waiting-title">
                    <div class="portal-panel__heading">
                        <div>
                            <h2 id="waiting-title">No suitable table?</h2>
                            <p>Add the dine-in customer to the waiting list. After seating, resume checkout from their occupied table.</p>
                        </div>
                    </div>
                    <form class="portal-form portal-form--grid" method="POST" action="{{ route('walk-in.checkout.waitlist') }}">
                        @csrf
                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                        @if ($lookup['matched'] && ! $lookup['booking_linked'])
                            <div class="portal-field portal-field--wide">
                                <label>
                                    <input type="checkbox" name="confirm_profile" value="1" required>
                                    Use {{ $lookup['name'] }}'s existing customer profile
                                </label>
                            </div>
                        @elseif (! $lookup['matched'])
                            <div class="portal-field">
                                <label for="wait_customer_name">Customer name</label>
                                <input id="wait_customer_name" name="new_customer_name" maxlength="150"
                                       value="{{ old('new_customer_name') }}" required>
                            </div>
                        @endif
                        <div class="portal-field">
                            <label for="waiting_party_size">Number of guests</label>
                            <input id="waiting_party_size" name="party_size" type="number" min="1" max="65535"
                                   value="{{ old('party_size', 1) }}" required>
                        </div>
                        <div class="portal-form__actions">
                            <button class="portal-button portal-button--quiet" type="submit">Add customer to waiting list</button>
                        </div>
                    </form>
                </section>
            @endif
        @endif
    @endif
@endsection
