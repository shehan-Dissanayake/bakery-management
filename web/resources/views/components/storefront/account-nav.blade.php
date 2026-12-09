@props(['mobile' => false])

@php
    $user = auth()->user();
    $internalPortals = [
        'BUSINESS_OWNER' => [
            'portalUrl' => route('owner.orders'),
            'logoutUrl' => route('owner.logout'),
        ],
        'OUTLET_STAFF' => [
            'portalUrl' => route('staff.dashboard'),
            'logoutUrl' => route('staff.logout'),
        ],
        'SUPPLIER' => [
            'portalUrl' => route('supplier.offers'),
            'logoutUrl' => route('supplier.logout'),
        ],
    ];
@endphp

@if ($user === null)
    <a href="{{ route('login') }}">Sign in @if($mobile)<span aria-hidden="true">↗</span>@endif</a>
@elseif ($user->role === 'CUSTOMER' && $user->is_active)
    <a href="{{ route('customer.profile') }}">My account @if($mobile)<span aria-hidden="true">↗</span>@endif</a>
    <a href="{{ route('customer.orders') }}">My orders @if($mobile)<span aria-hidden="true">↗</span>@endif</a>
    <form class="storefront-nav-signout" method="POST" action="{{ route('customer.logout') }}">
        @csrf
        <button type="submit" class="storefront-nav-signout__btn">Sign out</button>
    </form>
@elseif ($user->is_active && isset($internalPortals[$user->role]))
    <a href="{{ $internalPortals[$user->role]['portalUrl'] }}">Return to your portal @if($mobile)<span aria-hidden="true">↗</span>@endif</a>
    <form class="storefront-nav-signout" method="POST" action="{{ $internalPortals[$user->role]['logoutUrl'] }}">
        @csrf
        <button type="submit" class="storefront-nav-signout__btn">Sign out</button>
    </form>
@endif
