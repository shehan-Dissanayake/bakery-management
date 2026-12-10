@extends('layouts.internal')

@section('title', $canManage ? 'Dining table management' : 'Dining tables')
@section('page-title', $canManage ? 'Dining table management' : 'Dining tables')
@section('page-description', $canManage ? 'Manage seating capacity and occupancy at each outlet.' : 'See seating capacity and occupancy at your assigned outlet.')

@section('content')
    <div class="portal-stack">
        @if ($canManage)
            <section class="portal-panel">
                <h2>Add a table</h2>
                @if ($outlets->where('is_active', true)->isEmpty())
                    <p>No active outlets are available.</p>
                @else
                    <form class="portal-form portal-form--grid" method="POST" action="{{ route('owner.dining-tables.store') }}">
                        @csrf

                        <div class="portal-field">
                            <label for="outlet_id">Outlet</label>
                            <select id="outlet_id" name="outlet_id" required>
                                <option value="">Select an active outlet</option>
                                @foreach ($outlets->where('is_active', true) as $outlet)
                                    <option value="{{ $outlet->outlet_id }}" @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                        {{ $outlet->outlet_name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="portal-field">
                            <label for="table_label">Table label</label>
                            <input id="table_label" name="table_label" maxlength="80"
                                   value="{{ old('table_label') }}" required>
                        </div>

                        <div class="portal-field">
                            <label for="seating_capacity">Seating capacity</label>
                            <input id="seating_capacity" name="seating_capacity" type="number"
                                   min="1" max="65535" value="{{ old('seating_capacity') }}" required>
                        </div>

                        <div class="portal-form__actions portal-field--wide">
                            <button class="portal-button" type="submit">Add table</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif

        <section class="portal-panel">
            <h2>Tables by outlet</h2>
            @if ($filteredOutletId)
                <p>Filtered by outlet · <a href="{{ route('owner.dining-tables') }}">Show all tables</a></p>
            @endif
            @if ($tables->isEmpty())
                <p>No dining tables have been configured.</p>
            @else
                <div class="portal-table-wrap" role="region" aria-label="Tables by outlet" tabindex="0">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Outlet</th>
                                <th scope="col">Table</th>
                                <th scope="col">Seats</th>
                                <th scope="col">Table status</th>
                                <th scope="col">Occupancy</th>
                                @if ($canManage)
                                    <th scope="col">Action</th>
                                @endif

                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($tables as $table)
                                <tr>
                                    <td>{{ $table->outlet_name }}</td>
                                    <td>{{ $table->table_label }}</td>
                                    <td>
                                        <strong>{{ $table->seating_capacity }}</strong>
                                        @if ($canManage)
                                            <details class="portal-space-top" @if ((string) old('editing_table') === (string) $table->dining_table_id && $errors->has('new_seating_capacity')) open @endif>
                                                <summary class="portal-button portal-button--quiet">Edit seats</summary>
                                                <form class="portal-form--space-top" method="POST" action="{{ route('owner.dining-tables.capacity', $table->dining_table_id) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="editing_table" value="{{ $table->dining_table_id }}">
                                                    <div class="portal-field">
                                                        <label for="seats-{{ $table->dining_table_id }}">Seats for {{ $table->table_label }}</label>
                                                        <input id="seats-{{ $table->dining_table_id }}" type="number" name="new_seating_capacity"
                                                               min="1" max="65535" required
                                                               value="{{ (string) old('editing_table') === (string) $table->dining_table_id ? old('new_seating_capacity') : $table->seating_capacity }}">
                                                    </div>
                                                    <button class="portal-button" type="submit">Save seats</button>
                                                </form>
                                            </details>
                                        @endif

                                    </td>
                                    <td>
                                        <span @class(['portal-status', 'portal-status--active' => $table->is_active, 'portal-status--inactive' => ! $table->is_active])>
                                            {{ $table->is_active ? 'Active' : 'Inactive' }}
                                        </span>
                                    </td>
                                    <td>
                                        @if ($table->current_booking_id !== null)
                                            <span class="portal-status portal-status--occupied">Occupied</span><br>
                                            {{ $table->current_party_name }}
                                        @else
                                            <span class="portal-status">Free</span>
                                        @endif
                                    </td>
                                    @if ($canManage)
                                        <td>
                                            <form method="POST" action="{{ route('owner.dining-tables.active', ['dining_table_id' => $table->dining_table_id]) }}">
                                                @csrf
                                                <input type="hidden" name="is_active" value="{{ $table->is_active ? '0' : '1' }}">
                                                <button @class(['portal-button', 'portal-button--danger' => $table->is_active, 'portal-button--success' => ! $table->is_active])
                                                        type="submit" aria-label="{{ $table->is_active ? 'Deactivate' : 'Activate' }} {{ $table->table_label }} at {{ $table->outlet_name }}">
                                                    {{ $table->is_active ? 'Deactivate' : 'Activate' }}
                                                </button>
                                            </form>
                                            @if ($table->current_booking_id !== null)
                                                <small class="portal-field__hint">The seated customer must complete the visit before this table can be deactivated.</small>
                                            @endif
                                        </td>
                                    @endif

                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
