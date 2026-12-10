@extends('layouts.internal')

@section('title', 'Outlets')
@section('page-title', 'Outlets')

@section('content')
    <div class="portal-stack">
        <section class="portal-panel">
            <div class="portal-panel__heading">
                <h2>Outlet list</h2>
                <a class="portal-button" href="#add-outlet">Add outlet</a>
            </div>
            <form method="GET" action="{{ route('owner.outlets') }}" class="portal-form portal-form--grid">
                <div class="portal-field">
                    <label for="outlet-search">Name or address</label>
                    <input id="outlet-search" type="search" name="q" maxlength="150" value="{{ $filters['q'] ?? '' }}">
                </div>
                <div class="portal-field">
                    <label for="outlet-status">Status</label>
                    <select id="outlet-status" name="status">
                        <option value="">All statuses</option>
                        <option value="active" @selected(($filters['status'] ?? null) === 'active')>Active</option>
                        <option value="inactive" @selected(($filters['status'] ?? null) === 'inactive')>Inactive</option>
                    </select>
                </div>
                <div class="portal-form__actions portal-field--wide">
                    <button class="portal-button portal-button--quiet" type="submit">Filter outlets</button>
                    @if (isset($filters['q']) || isset($filters['status']))
                        <a href="{{ route('owner.outlets') }}">Clear filters</a>
                    @endif
                </div>
            </form>
            <ul class="outlet-directory">
                @forelse ($outlets as $outlet)
                    <li>
                        <div>
                            <strong>{{ $outlet->outlet_name }}</strong>
                            <p>{{ $outlet->address }}</p>
                        </div>
                        <span class="portal-status">{{ $outlet->is_active ? 'Active' : 'Inactive' }}</span>
                        <a class="portal-button portal-button--quiet" href="{{ route('owner.outlets.show', $outlet->outlet_id) }}" aria-label="Manage {{ $outlet->outlet_name }}">Manage</a>
                    </li>
                @empty
                    <li>No outlets match the current filters.</li>
                @endforelse
            </ul>
            @if ($outlets->hasPages())
                <div class="portal-pagination">{{ $outlets->links() }}</div>
            @endif
        </section>

        <section class="portal-panel" id="add-outlet">
            <h2>Add outlet</h2>
            <form class="portal-form portal-form--grid" method="POST" action="{{ route('owner.outlets.store') }}">
                @csrf
                @include('owner.outlet-fields', ['outlet' => null])
                <div class="portal-form__actions portal-field--wide">
                    <button class="portal-button" type="submit">Add outlet</button>
                </div>
            </form>
        </section>
    </div>
@endsection
