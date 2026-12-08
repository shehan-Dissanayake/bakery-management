<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dine-in bookings</title>
</head>
<body>
    <main>
        <h1>Dine-in bookings</h1>

        @unless ($isOwner)
            <p><a href="{{ route('staff.dashboard') }}">Outlet dashboard</a></p>
        @endunless

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        @if ($isOwner)
            <p><a href="{{ route('owner.orders') }}">Customer orders</a></p>
            <p><a href="{{ route('owner.dining-tables') }}">Manage dining tables</a></p>
            <form method="POST" action="{{ route('owner.logout') }}">
                @csrf
                <button type="submit">Sign out</button>
            </form>
        @else
            <form method="POST" action="{{ route('staff.logout') }}">
                @csrf
                <button type="submit">Sign out</button>
            </form>
        @endif

        @if ($isOwner)
            <section>
                <h2>Select an outlet</h2>
                <form method="GET" action="{{ route('dine-in.bookings') }}">
                    <label for="outlet_id">Outlet</label>
                    <select id="outlet_id" name="outlet_id" required>
                        <option value="">Select an active outlet</option>
                        @foreach ($outlets as $outlet)
                            <option value="{{ $outlet->outlet_id }}" @selected((string) $selectedOutletId === (string) $outlet->outlet_id)>
                                {{ $outlet->outlet_name }}
                            </option>
                        @endforeach
                    </select>
                    <button type="submit">Open outlet bookings</button>
                </form>
            </section>
        @elseif ($outlets->isNotEmpty())
            <p>Outlet: {{ $outlets->first()->outlet_name }}</p>
        @endif

        @if ($selectedOutletId === null)
            <p>Select an active outlet to view occupancy and manage bookings.</p>
        @else
            <section>
                <h2>Current occupancy</h2>
                @if ($tables->isEmpty())
                    <p>No active dining tables are configured for this outlet.</p>
                @else
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Table</th>
                                <th scope="col">Seats</th>
                                <th scope="col">Occupancy</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tables as $table)
                                <tr>
                                    <td>{{ $table->table_label }}</td>
                                    <td>{{ $table->seating_capacity }}</td>
                                    <td>
                                        @if ($table->current_booking_id !== null)
                                            <strong>Occupied</strong> by {{ $table->current_party_name }}
                                            ({{ $table->current_party_size }})
                                            <form method="POST" action="{{ route('dine-in.bookings.complete', ['booking_id' => $table->current_booking_id]) }}">
                                                @csrf
                                                <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                                <button type="submit">Complete visit and release table</button>
                                            </form>
                                        @else
                                            Free
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            <section>
                <h2>Find tables for a party</h2>
                <form method="GET" action="{{ route('dine-in.bookings') }}">
                    <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                    <label for="availability_party_size">Party size</label>
                    <input id="availability_party_size" name="party_size" type="number"
                           min="1" max="65535" value="{{ $partySize ?? '' }}" required>
                    <button type="submit">Show available tables</button>
                </form>
                @if ($partySize !== null)
                    @if ($availableTables->isEmpty())
                        <p>No free table currently fits a party of {{ $partySize }}. Add the party to the waiting list.</p>
                    @else
                        <p>Available for {{ $partySize }}:
                            @foreach ($availableTables as $table)
                                {{ $table->table_label }} ({{ $table->seating_capacity }} seats)@if (! $loop->last), @endif
                            @endforeach
                        </p>
                    @endif
                @endif
            </section>

            <section>
                <h2>Walk-in party</h2>
                @if ($isOwner)
                    <form method="POST" action="{{ route('dine-in.bookings.store') }}">
                        @csrf
                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                        <p>
                            <label for="party_name">Customer or party name</label>
                            <input id="party_name" name="party_name" maxlength="150"
                                   value="{{ old('party_name') }}" required>
                        </p>
                        <p>
                            <label for="party_size">Party size</label>
                            <input id="party_size" name="party_size" type="number" min="1" max="65535"
                                   value="{{ old('party_size', $partySize ?? '') }}" required>
                        </p>
                        @if ($availableTables->isNotEmpty())
                            <p>
                                <label for="dining_table_id">Seat at table</label>
                                <select id="dining_table_id" name="dining_table_id">
                                    @foreach ($availableTables as $table)
                                        <option value="{{ $table->dining_table_id }}">
                                            {{ $table->table_label }} ({{ $table->seating_capacity }} seats)
                                        </option>
                                    @endforeach
                                </select>
                            </p>
                            <button type="submit" name="mode" value="seat">Confirm walk-in and seat</button>
                        @else
                            <p>Check availability for this party size before seating.</p>
                        @endif
                    </form>

                    <h3>Add to waiting list</h3>
                    <form method="POST" action="{{ route('dine-in.bookings.store') }}">
                        @csrf
                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                        <p>
                            <label for="waiting_party_name">Customer or party name</label>
                            <input id="waiting_party_name" name="party_name" maxlength="150"
                                   value="{{ old('party_name') }}" required>
                        </p>
                        <p>
                            <label for="waiting_party_size">Party size</label>
                            <input id="waiting_party_size" name="party_size" type="number" min="1" max="65535"
                                   value="{{ old('party_size', $partySize ?? '') }}" required>
                        </p>
                        <button type="submit" name="mode" value="wait">Add party to waiting list</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('dine-in.bookings.customer-lookup') }}">
                        @csrf
                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                        <input type="hidden" name="party_size" value="{{ $partySize }}">
                        <p>
                            <label for="customer_lookup_phone">Exact customer phone</label>
                            <input id="customer_lookup_phone" name="phone" type="tel" inputmode="tel"
                                   autocomplete="off" maxlength="32" value="{{ old('phone') }}" required>
                        </p>
                        <button type="submit">Look up customer</button>
                    </form>

                    @if ($customerLookup)
                        @if ($customerLookup['matched'])
                            <p>
                                Profile found: <strong>{{ $customerLookup['name'] }}</strong>
                                ({{ $customerLookup['phone'] }}). Confirm the name before using this profile.
                            </p>
                        @else
                            <p>No exact match for {{ $customerLookup['phone'] }}. Create a walk-in profile below.</p>
                        @endif

                        @if ($availableTables->isNotEmpty())
                            <form method="POST" action="{{ route('dine-in.bookings.store') }}">
                                @csrf
                                <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                @if ($customerLookup['matched'])
                                    <input type="hidden" name="customer_profile_id" value="{{ $customerLookup['profile_id'] }}">
                                    <input type="hidden" name="customer_lookup_phone" value="{{ $customerLookup['phone'] }}">
                                    <p>
                                        <label>
                                            <input type="checkbox" name="confirm_profile" value="1" required>
                                            Use {{ $customerLookup['name'] }}’s profile
                                        </label>
                                    </p>
                                @else
                                    <input type="hidden" name="customer_lookup_phone" value="{{ $customerLookup['phone'] }}">
                                    <p>
                                        <label for="new_customer_name_seat">Customer name</label>
                                        <input id="new_customer_name_seat" name="new_customer_name" maxlength="150"
                                               value="{{ old('new_customer_name') }}" required>
                                    </p>
                                    <p>
                                        <label for="new_customer_phone_seat">Customer phone</label>
                                        <input id="new_customer_phone_seat" name="new_customer_phone" type="tel"
                                               value="{{ $customerLookup['phone'] }}" readonly required>
                                    </p>
                                @endif
                                <p>
                                    <label for="staff_party_size_seat">Party size</label>
                                    <input id="staff_party_size_seat" name="party_size" type="number" min="1" max="65535"
                                           value="{{ old('party_size', $partySize ?? '') }}" required>
                                </p>
                                <p>
                                    <label for="staff_dining_table_id">Seat at table</label>
                                    <select id="staff_dining_table_id" name="dining_table_id" required>
                                        @foreach ($availableTables as $table)
                                            <option value="{{ $table->dining_table_id }}">
                                                {{ $table->table_label }} ({{ $table->seating_capacity }} seats)
                                            </option>
                                        @endforeach
                                    </select>
                                </p>
                                <button type="submit" name="mode" value="seat">Confirm walk-in and seat</button>
                            </form>
                        @else
                            <p>Check availability for this party size before seating.</p>
                        @endif

                        <h3>Add to waiting list</h3>
                        <form method="POST" action="{{ route('dine-in.bookings.store') }}">
                            @csrf
                            <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                            @if ($customerLookup['matched'])
                                <input type="hidden" name="customer_profile_id" value="{{ $customerLookup['profile_id'] }}">
                                <input type="hidden" name="customer_lookup_phone" value="{{ $customerLookup['phone'] }}">
                                <p>
                                    <label>
                                        <input type="checkbox" name="confirm_profile" value="1" required>
                                        Use {{ $customerLookup['name'] }}’s profile
                                    </label>
                                </p>
                            @else
                                <input type="hidden" name="customer_lookup_phone" value="{{ $customerLookup['phone'] }}">
                                <p>
                                    <label for="new_customer_name_wait">Customer name</label>
                                    <input id="new_customer_name_wait" name="new_customer_name" maxlength="150"
                                           value="{{ old('new_customer_name') }}" required>
                                </p>
                                <p>
                                    <label for="new_customer_phone_wait">Customer phone</label>
                                    <input id="new_customer_phone_wait" name="new_customer_phone" type="tel"
                                           value="{{ $customerLookup['phone'] }}" readonly required>
                                </p>
                            @endif
                            <p>
                                <label for="staff_party_size_wait">Party size</label>
                                <input id="staff_party_size_wait" name="party_size" type="number" min="1" max="65535"
                                       value="{{ old('party_size', $partySize ?? '') }}" required>
                            </p>
                            <button type="submit" name="mode" value="wait">Add party to waiting list</button>
                        </form>
                    @endif
                @endif
                <p>Waiting-list entries do not reserve a table.</p>
            </section>

            <section>
                <h2>Waiting list</h2>
                @if ($waitingBookings->isEmpty())
                    <p>No parties are waiting.</p>
                @else
                    <table>
                        <thead>
                            <tr>
                                <th scope="col">Party</th>
                                <th scope="col">Size</th>
                                <th scope="col">Added</th>
                                <th scope="col">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($waitingBookings as $booking)
                                @php($suitableTables = $freeTables->where('seating_capacity', '>=', $booking->party_size))
                                <tr>
                                    <td>{{ $booking->party_name }}</td>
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
                                                <button type="submit">Seat waiting party</button>
                                            </form>
                                        @else
                                            <p>No free table currently fits.</p>
                                        @endif
                                        <form method="POST" action="{{ route('dine-in.bookings.cancel', ['booking_id' => $booking->booking_id]) }}">
                                            @csrf
                                            <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                                            <button type="submit">Cancel waiting party</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>
        @endif
    </main>
</body>
</html>
