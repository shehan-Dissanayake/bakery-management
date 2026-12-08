<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Dining tables</title>
</head>
<body>
    <main>
        <h1>Dining table management</h1>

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

        <p><a href="{{ route('owner.orders') }}">Customer orders</a></p>
        <p><a href="{{ route('dine-in.bookings') }}">Dine-in bookings</a></p>

        <section>
            <h2>Add a table</h2>
            @if ($outlets->where('is_active', true)->isEmpty())
                <p>No active outlets are available.</p>
            @else
                <form method="POST" action="{{ route('owner.dining-tables.store') }}">
                    @csrf

                    <p>
                        <label for="outlet_id">Outlet</label>
                        <select id="outlet_id" name="outlet_id" required>
                            <option value="">Select an active outlet</option>
                            @foreach ($outlets->where('is_active', true) as $outlet)
                                <option value="{{ $outlet->outlet_id }}" @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                    {{ $outlet->outlet_name }}
                                </option>
                            @endforeach
                        </select>
                    </p>

                    <p>
                        <label for="table_label">Table label</label>
                        <input id="table_label" name="table_label" maxlength="80"
                               value="{{ old('table_label') }}" required>
                    </p>

                    <p>
                        <label for="seating_capacity">Seating capacity</label>
                        <input id="seating_capacity" name="seating_capacity" type="number"
                               min="1" max="65535" value="{{ old('seating_capacity') }}" required>
                    </p>

                    <button type="submit">Add table</button>
                </form>
            @endif
        </section>

        <section>
            <h2>Tables by outlet</h2>
            @if ($tables->isEmpty())
                <p>No dining tables have been configured.</p>
            @else
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Outlet</th>
                            <th scope="col">Table</th>
                            <th scope="col">Seats</th>
                            <th scope="col">Table status</th>
                            <th scope="col">Occupancy</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tables as $table)
                            <tr>
                                <td>{{ $table->outlet_name }}</td>
                                <td>{{ $table->table_label }}</td>
                                <td>{{ $table->seating_capacity }}</td>
                                <td>{{ $table->is_active ? 'Active' : 'Inactive' }}</td>
                                <td>
                                    @if ($table->current_booking_id !== null)
                                        Customer: {{ $table->current_party_name }}
                                    @else
                                        Free
                                    @endif
                                </td>
                                <td>
                                    <form method="POST" action="{{ route('owner.dining-tables.active', ['dining_table_id' => $table->dining_table_id]) }}">
                                        @csrf
                                        <input type="hidden" name="is_active" value="{{ $table->is_active ? '0' : '1' }}">
                                        <button type="submit">
                                            {{ $table->is_active ? 'Deactivate' : 'Activate' }}
                                        </button>
                                    </form>
                                    @if ($table->current_booking_id !== null)
                                        <small>The seated customer must complete the visit before this table can be deactivated.</small>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <p><a href="{{ route('owner.orders') }}">Back to customer orders</a></p>
    </main>
</body>
</html>
