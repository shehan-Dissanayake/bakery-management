@extends('layouts.internal')

@section('title', 'Customers')
@section('page-title', 'Customers')

@section('content')
<div class="portal-stack">
    <section class="portal-panel" aria-label="Customer filters">
        <form method="GET" action="{{ route('owner.customers') }}" class="portal-form portal-form--grid">
            <div class="portal-field portal-field--wide">
                <label for="customer-search">Customer name or phone</label>
                <input id="customer-search" name="q" type="search" value="{{ $filters['q'] ?? '' }}" maxlength="150">
            </div>
            <div class="portal-field">
                <label for="customer-type">Account type</label>
                <select id="customer-type" name="type">
                    <option value="">All profiles</option>
                    <option value="online" @selected(($filters['type'] ?? '') === 'online')>Online account</option>
                    <option value="walk-in" @selected(($filters['type'] ?? '') === 'walk-in')>Walk-in only</option>
                </select>
            </div>
            <div class="portal-field">
                <label for="customer-status">Login status</label>
                <select id="customer-status" name="status">
                    <option value="">Any login status</option>
                    <option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option>
                    <option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option>
                </select>
            </div>
            <div class="portal-form__actions portal-field--wide">
                <button type="submit" class="portal-button">Filter customers</button>
                @if (array_filter($filters))
                    <a href="{{ route('owner.customers') }}">Clear filters</a>
                @endif
            </div>
        </form>
    </section>

    <section class="portal-panel" aria-labelledby="customer-directory">
        <h2 id="customer-directory">Customer directory</h2>
        <ul class="customer-directory">
            @forelse ($customers as $customer)
                <li>
                    <div><strong>{{ $customer->name }}</strong><br>{{ $customer->phone }}</div>
                    <div>
                        {{ $customer->user_id ? 'Online account' : 'Walk-in only' }}
                        @if ($customer->user_id)
                            <span class="portal-status">{{ $customer->is_active ? 'Active' : 'Inactive' }}</span>
                        @endif
                    </div>
                    <div>
                        <strong>{{ $customer->purchase_count }}</strong> {{ Str::plural('purchase', (int) $customer->purchase_count) }}<br>
                        Last purchase {{ $customer->last_purchase_at ? \Illuminate\Support\Carbon::parse($customer->last_purchase_at)->toFormattedDateString() : '—' }}
                    </div>
                    <a class="portal-button portal-button--quiet" href="{{ route('owner.customers.show', $customer->customer_profile_id) }}" aria-label="View customer {{ $customer->name }}">View customer</a>
                </li>
            @empty
                <li>No customers match these filters.</li>
            @endforelse
        </ul>
        @if ($customers->hasPages())
            <div class="portal-pagination">{{ $customers->links() }}</div>
        @endif
    </section>
</div>
@endsection
