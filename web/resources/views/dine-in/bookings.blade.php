@extends('layouts.internal')

@section('title', 'Dine-in bookings')
@section('page-eyebrow', $isOwner ? 'Owner workspace' : 'Outlet staff workspace')
@section('page-title', 'Dine-in bookings')
@section('page-description', 'Scan table availability, seat walk-in parties, and keep the waiting list moving.')

@section('content')
    <div class="portal-stack">
        @if ($isOwner)
            <section class="portal-panel" aria-labelledby="outlet-select-title">
                <div class="portal-panel__heading">
                    <div>
                        <h2 id="outlet-select-title">Choose an outlet</h2>
                        <p>Select an active location to view its table occupancy and manage visits.</p>
                    </div>
                </div>
                @if ($outlets->isEmpty())
                    <div class="portal-empty-state">
                        <strong>No active outlets available</strong>
                        <p>An active outlet is required before bookings can be managed.</p>
                    </div>
                @else
                    <form class="portal-form portal-form--grid" method="GET" action="{{ route('dine-in.bookings') }}">
                        <div class="portal-field">
                            <label for="outlet_id">Outlet</label>
                            <select id="outlet_id" name="outlet_id" required>
                                <option value="">Select an active outlet</option>
                                @foreach ($outlets as $outlet)
                                    <option value="{{ $outlet->outlet_id }}" @selected((string) $selectedOutletId === (string) $outlet->outlet_id)>
                                        {{ $outlet->outlet_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="portal-form__actions">
                            <button class="portal-button" type="submit">Open outlet bookings</button>
                        </div>
                    </form>
                @endif
            </section>
        @elseif ($outlets->isNotEmpty())
            <section class="portal-outlet-banner" aria-label="Assigned outlet">
                <div>
                    <span class="portal-outlet-banner__label">Assigned outlet</span>
                    <strong>{{ $outlets->first()->outlet_name }}</strong>
                </div>
                <p class="portal-outlet-banner__note">Bookings and walk-in profiles are limited to this location.</p>
            </section>
        @endif

        @if ($selectedOutletId === null)
            <div class="portal-empty-state">
                <strong>Select an active outlet to get started</strong>
                <p>Table occupancy, availability, and booking actions will appear here.</p>
            </div>
        @else
            <div class="portal-booking-panels">
                <section class="portal-panel" aria-labelledby="occupancy-title">
                    <div class="portal-panel__heading">
                        <div>
                            <h2 id="occupancy-title">Current occupancy</h2>
                            <p>Open visits are marked occupied. Complete a visit to release its table.</p>
                        </div>
                    </div>

                    @if ($tables->isEmpty())
                        <div class="portal-empty-state">
                            <strong>No active dining tables</strong>
                            <p>There are no active tables configured for this outlet.</p>
                        </div>
                    @else
                        <div class="portal-table-wrap">
                            <table class="portal-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Table</th>
                                        <th scope="col">Seats</th>
                                        <th scope="col">Occupancy and actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($tables as $table)
                                        <tr>
                                            <td><strong>{{ $table->table_label }}</strong></td>
                                            <td>{{ $table->seating_capacity }}</td>
                                            <td>
                                                @if ($table->current_booking_id !== null)
                                                    <span class="portal-status portal-status--occupied">Occupied</span>
                                                    <span> {{ $table->current_party_name }} · {{ $table->current_party_size }} guests</span>
                                                    <a class="portal-link" href="{{ route('walk-in.checkout', ['booking_id' => $table->current_booking_id]) }}">Continue to checkout</a>
                                                    <form class="portal-form__actions" method="POST" action="{{ route('dine-in.bookings.complete', ['booking_id' => $table->current_booking_id]) }}">
                                                        @csrf
                                                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                                        <button class="portal-button portal-button--success" type="submit">Complete visit and release table</button>
                                                    </form>
                                                @else
                                                    <span class="portal-status portal-status--active">Free</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>

                <section class="portal-panel" aria-labelledby="availability-title">
                    <div class="portal-panel__heading">
                        <div>
                            <h2 id="availability-title">Table availability</h2>
                            <p>Find free tables that fit the number of guests before seating a walk-in customer.</p>
                        </div>
                    </div>
                    <form class="portal-form portal-form--grid" method="GET" action="{{ route('dine-in.bookings') }}">
                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                        <div class="portal-field">
                            <label for="availability_party_size">Number of guests</label>
                            <input id="availability_party_size" name="party_size" type="number"
                                   min="1" max="65535" value="{{ $partySize ?? '' }}" required>
                        </div>
                        <div class="portal-form__actions">
                            <button class="portal-button" type="submit">Show available tables</button>
                        </div>
                    </form>

                    @if ($partySize !== null)
                        <div class="portal-callout portal-space-top {{ $availableTables->isEmpty() ? 'portal-callout--warning' : 'portal-callout--success' }}">
                            @if ($availableTables->isEmpty())
                                No free table currently fits {{ $partySize }} guests. Add the customer to the waiting list.
                            @else
                                <strong>Available for {{ $partySize }} guests:</strong>
                                @foreach ($availableTables as $table)
                                    {{ $table->table_label }} ({{ $table->seating_capacity }} seats)@if (! $loop->last), @endif
                                @endforeach
                            @endif
                        </div>
                    @endif
                </section>

                <section class="portal-panel" aria-labelledby="walkin-title">
                    <div class="portal-panel__heading">
                        <div>
                            <h2 id="walkin-title">Walk-in customer</h2>
                            <p>Seat a walk-in customer at a free table or add them to the waiting list.</p>
                        </div>
                    </div>

                    @if ($isOwner)
                        <div class="portal-lookup-forms">
                            <form method="POST" action="{{ route('dine-in.bookings.store') }}">
                                @csrf
                                <h3>Seat walk-in now</h3>
                                <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                <div class="portal-field">
                                    <label for="party_name">Customer name</label>
                                    <input id="party_name" name="party_name" maxlength="150"
                                           value="{{ old('party_name') }}" required>
                                </div>
                                <div class="portal-field">
                                    <label for="party_size">Number of guests</label>
                                    <input id="party_size" name="party_size" type="number" min="1" max="65535"
                                           value="{{ old('party_size', $partySize ?? '') }}" required>
                                </div>
                                @if ($availableTables->isNotEmpty())
                                    <div class="portal-field">
                                        <label for="dining_table_id">Seat at table</label>
                                        <select id="dining_table_id" name="dining_table_id">
                                            @foreach ($availableTables as $table)
                                                <option value="{{ $table->dining_table_id }}">
                                                    {{ $table->table_label }} ({{ $table->seating_capacity }} seats)
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <button class="portal-button" type="submit" name="mode" value="seat">Seat walk-in customer</button>
                                @else
                                    <p class="portal-callout portal-callout--warning">Check table availability for this number of guests before seating.</p>
                                @endif
                            </form>

                            <form method="POST" action="{{ route('dine-in.bookings.store') }}">
                                @csrf
                                <h3>Add to waiting list</h3>
                                <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                <div class="portal-field">
                                    <label for="waiting_party_name">Customer name</label>
                                    <input id="waiting_party_name" name="party_name" maxlength="150"
                                           value="{{ old('party_name') }}" required>
                                </div>
                                <div class="portal-field">
                                    <label for="waiting_party_size">Number of guests</label>
                                    <input id="waiting_party_size" name="party_size" type="number" min="1" max="65535"
                                           value="{{ old('party_size', $partySize ?? '') }}" required>
                                </div>
                                <button class="portal-button portal-button--quiet" type="submit" name="mode" value="wait">Add customer to waiting list</button>
                            </form>
                        </div>
                    @else
                        <div class="portal-lookup-forms">
                            <form method="POST" action="{{ route('dine-in.bookings.customer-lookup') }}">
                                @csrf
                                <h3>Find a walk-in profile</h3>
                                <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                <input type="hidden" name="party_size" value="{{ $partySize }}">
                                <div class="portal-field">
                                    <label for="customer_lookup_phone">Exact customer phone</label>
                                    <input id="customer_lookup_phone" name="phone" type="tel" inputmode="tel"
                                           autocomplete="off" maxlength="32" value="{{ old('phone') }}" required>
                                </div>
                                <button class="portal-button" type="submit">Look up customer</button>
                                <small>Only an exact phone match is shown for this visit.</small>
                            </form>
                        </div>

                        @if ($customerLookup)
                            @if ($customerLookup['matched'])
                                <p class="portal-callout portal-space-top portal-callout--success">
                                    Profile found: <strong>{{ $customerLookup['name'] }}</strong> ({{ $customerLookup['phone'] }}).
                                    Confirm the name before using this profile.
                                </p>
                            @else
                                <p class="portal-callout portal-space-top">
                                    No exact match for {{ $customerLookup['phone'] }}. Create a walk-in profile below.
                                </p>
                            @endif

                            @if ($availableTables->isNotEmpty())
                                <form class="portal-form portal-form--grid portal-form--space-top" method="POST" action="{{ route('dine-in.bookings.store') }}">
                                    @csrf
                                    <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                    @if ($customerLookup['matched'])
                                        <input type="hidden" name="customer_profile_id" value="{{ $customerLookup['profile_id'] }}">
                                        <input type="hidden" name="customer_lookup_phone" value="{{ $customerLookup['phone'] }}">
                                        <div class="portal-field portal-field--wide">
                                            <label>
                                                <input type="checkbox" name="confirm_profile" value="1" required>
                                                Use {{ $customerLookup['name'] }}’s profile
                                            </label>
                                        </div>
                                    @else
                                        <input type="hidden" name="customer_lookup_phone" value="{{ $customerLookup['phone'] }}">
                                        <div class="portal-field">
                                            <label for="new_customer_name_seat">Customer name</label>
                                            <input id="new_customer_name_seat" name="new_customer_name" maxlength="150"
                                                   value="{{ old('new_customer_name') }}" required>
                                        </div>
                                        <div class="portal-field">
                                            <label for="new_customer_phone_seat">Customer phone</label>
                                            <input id="new_customer_phone_seat" name="new_customer_phone" type="tel"
                                                   value="{{ $customerLookup['phone'] }}" readonly required>
                                        </div>
                                    @endif
                                    <div class="portal-field">
                                        <label for="staff_party_size_seat">Number of guests</label>
                                        <input id="staff_party_size_seat" name="party_size" type="number" min="1" max="65535"
                                               value="{{ old('party_size', $partySize ?? '') }}" required>
                                    </div>
                                    <div class="portal-field">
                                        <label for="staff_dining_table_id">Seat at table</label>
                                        <select id="staff_dining_table_id" name="dining_table_id" required>
                                            @foreach ($availableTables as $table)
                                                <option value="{{ $table->dining_table_id }}">
                                                    {{ $table->table_label }} ({{ $table->seating_capacity }} seats)
                                                </option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="portal-form__actions portal-field--wide">
                                        <button class="portal-button" type="submit" name="mode" value="seat">Seat walk-in customer</button>
                                    </div>
                                </form>
                            @else
                                <p class="portal-callout portal-space-top portal-callout--warning">
                                    Check table availability for this number of guests before seating.
                                </p>
                            @endif

                            <div class="portal-lookup-forms">
                                <form method="POST" action="{{ route('dine-in.bookings.store') }}">
                                    @csrf
                                    <h3>Add to waiting list</h3>
                                    <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                    @if ($customerLookup['matched'])
                                        <input type="hidden" name="customer_profile_id" value="{{ $customerLookup['profile_id'] }}">
                                        <input type="hidden" name="customer_lookup_phone" value="{{ $customerLookup['phone'] }}">
                                        <div class="portal-field">
                                            <label>
                                                <input type="checkbox" name="confirm_profile" value="1" required>
                                                Use {{ $customerLookup['name'] }}’s profile
                                            </label>
                                        </div>
                                    @else
                                        <input type="hidden" name="customer_lookup_phone" value="{{ $customerLookup['phone'] }}">
                                        <div class="portal-field">
                                            <label for="new_customer_name_wait">Customer name</label>
                                            <input id="new_customer_name_wait" name="new_customer_name" maxlength="150"
                                                   value="{{ old('new_customer_name') }}" required>
                                        </div>
                                        <div class="portal-field">
                                            <label for="new_customer_phone_wait">Customer phone</label>
                                            <input id="new_customer_phone_wait" name="new_customer_phone" type="tel"
                                                   value="{{ $customerLookup['phone'] }}" readonly required>
                                        </div>
                                    @endif
                                    <div class="portal-field">
                                        <label for="staff_party_size_wait">Number of guests</label>
                                        <input id="staff_party_size_wait" name="party_size" type="number" min="1" max="65535"
                                               value="{{ old('party_size', $partySize ?? '') }}" required>
                                    </div>
                                    <button class="portal-button portal-button--quiet" type="submit" name="mode" value="wait">Add customer to waiting list</button>
                                </form>
                            </div>
                        @endif
                    @endif

                    <p class="portal-field__hint" style="margin: 1rem 0 0">Waiting-list entries do not reserve a table.</p>
                </section>

                <section class="portal-panel" aria-labelledby="waiting-title">
                    <div class="portal-panel__heading">
                        <div>
                            <h2 id="waiting-title">Waiting list</h2>
                            <p>Seat a waiting customer only when a suitable table is free.</p>
                        </div>
                    </div>
                    @if ($waitingBookings->isEmpty())
                        <div class="portal-empty-state">
                            <strong>No parties are waiting</strong>
                            <p>New waiting-list entries will appear here.</p>
                        </div>
                    @else
                        <div class="portal-table-wrap">
                            <table class="portal-table">
                                <thead>
                                    <tr>
                                        <th scope="col">Customer</th>
                                        <th scope="col">Guests</th>
                                        <th scope="col">Added</th>
                                        <th scope="col">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($waitingBookings as $booking)
                                        @php($suitableTables = $freeTables->where('seating_capacity', '>=', $booking->party_size))
                                        <tr>
                                            <td><strong>{{ $booking->party_name }}</strong></td>
                                            <td>{{ $booking->party_size }}</td>
                                            <td>{{ $booking->created_at }}</td>
                                            <td>
                                                @if ($suitableTables->isNotEmpty())
                                                    <form method="POST" action="{{ route('dine-in.bookings.seat', ['booking_id' => $booking->booking_id]) }}">
                                                        @csrf
                                                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                                        <label for="waiting-table-{{ $booking->booking_id }}">Table</label>
                                                        <select id="waiting-table-{{ $booking->booking_id }}" name="dining_table_id" required>
                                                            @foreach ($suitableTables as $table)
                                                                <option value="{{ $table->dining_table_id }}">
                                                                    {{ $table->table_label }} ({{ $table->seating_capacity }} seats)
                                                                </option>
                                                            @endforeach
                                                        </select>
                                                        <button class="portal-button portal-button--success" type="submit">Seat waiting customer</button>
                                                    </form>
                                                @else
                                                    <p>No free table currently fits.</p>
                                                @endif
                                                <form method="POST" action="{{ route('dine-in.bookings.cancel', ['booking_id' => $booking->booking_id]) }}">
                                                    @csrf
                                                    <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                                    <button class="portal-button portal-button--danger" type="submit">Cancel waiting customer</button>
                                                </form>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </section>
            </div>
        @endif
    </div>
@endsection
