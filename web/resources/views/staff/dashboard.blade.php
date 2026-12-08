@extends('layouts.internal')

@section('title', $outlet->outlet_name.' staff dashboard')
@section('page-eyebrow', 'Outlet staff workspace')
@section('page-title', 'Your shift starts here')
@section('page-description', 'Use the shortcuts below to manage dine-in visits or check what is available at your outlet.')

@section('content')
    <div class="portal-stack">
        <section class="portal-outlet-banner" aria-label="Assigned outlet">
            <div>
                <span class="portal-outlet-banner__label">Your assigned outlet</span>
                <strong>{{ $outlet->outlet_name }}</strong>
            </div>
            <p class="portal-outlet-banner__note">Your account is scoped to this outlet. Inventory is read-only here.</p>
        </section>

        <nav class="portal-quick-links" aria-label="Outlet staff tasks">
            <a class="portal-quick-link" href="{{ route('dine-in.bookings') }}">
                <strong>Dine-in bookings</strong>
                <span>Look up walk-in customers, seat a party, and complete visits →</span>
            </a>
            <a class="portal-quick-link" href="{{ route('staff.inventory') }}">
                <strong>View inventory</strong>
                <span>Check on-hand, reserved, and available stock for this outlet →</span>
            </a>
        </nav>
    </div>
@endsection
