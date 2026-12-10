@extends('layouts.internal')

@section('title', 'Walk-in checkout')
@section('page-title', 'Walk-in checkout')

@push('portal-assets')
    @vite('resources/js/walk-in-checkout.js')
@endpush

@section('content')
    <div class="portal-stack">
        @if ($isOwner)
            <form class="portal-panel portal-form portal-form--grid" method="GET" action="{{ route('walk-in.checkout') }}">
                <input type="hidden" name="section" value="{{ $section }}">
                <div class="portal-field">
                    <label for="outlet_id">Outlet</label>
                    <select id="outlet_id" name="outlet_id" required>
                        <option value="">Select an outlet</option>
                        @foreach ($outlets as $outlet)
                            <option value="{{ $outlet->outlet_id }}" @selected((int) $outlet->outlet_id === $selectedOutletId)>
                                {{ $outlet->outlet_name }}{{ $outlet->is_active ? '' : ' (inactive)' }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="portal-form__actions">
                    <button class="portal-button portal-button--quiet" type="submit">Choose outlet</button>
                </div>
            </form>
        @else
            <p class="walk-in-outlet-name">{{ $selectedOutletName }}</p>
        @endif

        <nav class="walk-in-sections" aria-label="Walk-in workspace">
            @foreach (['sale' => 'New sale', 'tables' => 'Tables and visits', 'waiting' => 'Waiting list', 'recent' => 'Recent sales'] as $key => $label)
                <a class="portal-button {{ $section === $key ? '' : 'portal-button--quiet' }}"
                   href="{{ route('walk-in.checkout', ['outlet_id' => $selectedOutletActive || $key === 'recent' ? $selectedOutletId : null, 'section' => $key, 'booking_id' => $key === 'sale' ? $booking?->booking_id : null]) }}"
                   @if ($section === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        @if ($selectedOutletId === null)
            <p class="portal-empty-state">Choose an outlet to open this workspace.</p>
        @else
            @include('walk-in.workspace-'.$section)
        @endif
    </div>
@endsection
