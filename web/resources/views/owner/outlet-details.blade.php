@extends('layouts.internal')

@section('title', $outlet->outlet_name)
@section('page-title', $outlet->outlet_name)

@section('content')
    <div class="portal-stack">
        <section class="portal-panel outlet-overview">
            <div class="portal-panel__heading">
                <div>
                    <span class="portal-status">{{ $outlet->is_active ? 'Active' : 'Inactive' }}</span>
                    <p>{{ $outlet->address }}</p>
                </div>
                <a class="portal-button portal-button--quiet" href="{{ route('owner.outlets') }}">Back to outlets</a>
            </div>
            <nav class="portal-form__actions" aria-label="Outlet records">
                <a class="portal-button portal-button--quiet" href="{{ route('owner.inventory', ['outlet_id' => $outlet->outlet_id]) }}">Inventory</a>
                <a class="portal-button portal-button--quiet" href="{{ route('owner.users', ['outlet_id' => $outlet->outlet_id]) }}">Assigned staff ({{ $staffCount }})</a>
                <a class="portal-button portal-button--quiet" href="{{ route('owner.dining-tables', ['outlet_id' => $outlet->outlet_id]) }}">Dining tables ({{ $tableCount }})</a>
                <a class="portal-button portal-button--quiet" href="{{ route('walk-in.checkout', ['outlet_id' => $outlet->outlet_id, 'section' => 'recent']) }}">Recent sales</a>
            </nav>
        </section>

        <section class="portal-panel">
            <h2>Edit outlet details</h2>
            <form class="portal-form portal-form--grid" method="POST" action="{{ route('owner.outlets.update', $outlet->outlet_id) }}">
                @csrf
                @method('PATCH')
                @include('owner.outlet-fields')
                <div class="portal-form__actions portal-field--wide">
                    <button class="portal-button" type="submit">Save details</button>
                </div>
            </form>
        </section>

        <section class="portal-panel">
            <h2>Outlet lifecycle</h2>
            <form method="POST" action="{{ route('owner.outlets.status', $outlet->outlet_id) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="is_active" value="{{ $outlet->is_active ? 0 : 1 }}">
                <button class="portal-button portal-button--quiet" type="submit">{{ $outlet->is_active ? 'Deactivate outlet' : 'Activate outlet' }}</button>
            </form>

            <details class="outlet-deletion portal-space-top">
                <summary>Permanent deletion</summary>
                <p>Only outlets without linked records can be deleted.</p>
                <form class="portal-form" method="POST" action="{{ route('owner.outlets.destroy', $outlet->outlet_id) }}">
                    @csrf
                    @method('DELETE')
                    <label><input type="checkbox" name="confirm_delete" value="1" required> Confirm permanent deletion</label>
                    <div class="portal-form__actions"><button class="portal-button portal-button--danger" type="submit">Delete outlet permanently</button></div>
                </form>
            </details>
        </section>
    </div>
@endsection
