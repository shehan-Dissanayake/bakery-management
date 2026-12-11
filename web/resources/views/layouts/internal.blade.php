@php($currentUser = auth()->user())
@php($isOwner = $currentUser?->role === 'BUSINESS_OWNER')
@php($isOutletStaff = $currentUser?->role === 'OUTLET_STAFF')
@php($isSupplierSignIn = request()->routeIs('supplier.login'))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f0e7">
    <title>@yield('title', 'Operations') — The Flour Room</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,500;12..96,600;12..96,700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&display=swap" rel="stylesheet">
    @vite('resources/css/internal-portal.css')
    @stack('portal-assets')
</head>
<body class="portal-body">
    <a class="portal-skip-link" href="#portal-main">Skip to content</a>
    <header class="portal-header">
        <div class="portal-header__inner">
            <a class="portal-brand" href="{{ $isSupplierSignIn ? route('supplier.login') : ($isOwner ? route('owner.orders') : ($isOutletStaff ? route('staff.dashboard') : route('storefront.home'))) }}">
                <span class="portal-brand__mark" aria-hidden="true">f.</span>
                <span>
                    <strong>The Flour Room</strong>
                    <small>Bakery operations</small>
                </span>
            </a>

            @if ($isSupplierSignIn)
                <span class="portal-header__context">Supplier portal</span>
            @elseif ($isOwner)
                <nav class="portal-nav" aria-label="Owner navigation">
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.orders', 'owner.orders.show')])
                       href="{{ route('owner.orders') }}" @if (request()->routeIs('owner.orders', 'owner.orders.show')) aria-current="page" @endif>
                        Orders
                    </a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.users*')])
                       href="{{ route('owner.users') }}" @if (request()->routeIs('owner.users*')) aria-current="page" @endif>
                        Staff &amp; suppliers
                    </a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.customers*')])
                       href="{{ route('owner.customers') }}" @if (request()->routeIs('owner.customers')) aria-current="page" @endif>Customers</a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.catalog*')])
                       href="{{ route('owner.catalog') }}" @if (request()->routeIs('owner.catalog*')) aria-current="page" @endif>
                        Catalog
                    </a>
                    <a class="portal-nav__link" href="{{ route('owner.price-history') }}" @if (request()->routeIs('owner.price-history')) aria-current="page" @endif>Price history</a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.packaging*')])
                       href="{{ route('owner.packaging') }}" @if (request()->routeIs('owner.packaging')) aria-current="page" @endif>Packaging</a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.delivery*')])
                       href="{{ route('owner.delivery') }}" @if (request()->routeIs('owner.delivery')) aria-current="page" @endif>Delivery settings</a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.inventory*', 'owner.replenishment*')])
                       href="{{ route('owner.inventory') }}" @if (request()->routeIs('owner.inventory')) aria-current="page" @endif>
                        Inventory
                    </a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.outlets*')])
                       href="{{ route('owner.outlets') }}" @if (request()->routeIs('owner.outlets')) aria-current="page" @endif>
                        Outlets
                    </a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('owner.dining-tables')])
                       href="{{ route('owner.dining-tables') }}" @if (request()->routeIs('owner.dining-tables')) aria-current="page" @endif>
                        Dining tables
                    </a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('walk-in.*', 'dine-in.bookings')])
                       href="{{ route('walk-in.checkout') }}" @if (request()->routeIs('walk-in.*')) aria-current="page" @endif>
                        Walk-in checkout
                    </a>
                    <a class="portal-nav__link" href="{{ route('storefront.home') }}">View storefront</a>
                </nav>
                <form class="portal-header__signout portal-header__signout--desktop" method="POST" action="{{ route('owner.logout') }}">
                    @csrf
                    <button class="portal-button portal-button--quiet" type="submit">Sign out</button>
                </form>
                <details class="portal-mobile-nav">
                    <summary aria-label="Open owner navigation"><span aria-hidden="true">☰</span><span>Menu</span></summary>
                    <nav class="portal-mobile-nav__panel" aria-label="Owner navigation">
                        <a href="{{ route('owner.orders') }}">Orders</a>
                        <a href="{{ route('owner.users') }}">Staff &amp; suppliers</a>
                        <a href="{{ route('owner.customers') }}">Customers</a>
                        <a href="{{ route('owner.catalog') }}">Catalog</a>
                        <a href="{{ route('owner.price-history') }}">Price history</a>
                        <a href="{{ route('owner.packaging') }}">Packaging</a>
                        <a href="{{ route('owner.delivery') }}">Delivery settings</a>
                        <a href="{{ route('owner.inventory') }}">Inventory</a>
                        <a href="{{ route('owner.outlets') }}">Outlets</a>
                        <a href="{{ route('owner.dining-tables') }}">Dining tables</a>
                        <a href="{{ route('walk-in.checkout') }}">Walk-in checkout</a>
                        <a href="{{ route('storefront.home') }}">View storefront</a>
                        <form method="POST" action="{{ route('owner.logout') }}">
                            @csrf
                            <button class="portal-button portal-button--quiet" type="submit">Sign out</button>
                        </form>
                    </nav>
                </details>
            @elseif ($isOutletStaff)
                @php($staffReadLinks = ['staff.orders' => 'Orders', 'staff.catalog' => 'Catalog', 'staff.dining-tables' => 'Dining tables'])
                <nav class="portal-nav" aria-label="Outlet staff navigation">
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('staff.dashboard')])
                       href="{{ route('staff.dashboard') }}" @if (request()->routeIs('staff.dashboard')) aria-current="page" @endif>
                        Dashboard
                    </a>
                    @foreach ($staffReadLinks as $routeName => $label)
                        <a @class(['portal-nav__link', 'is-active' => request()->routeIs($routeName, $routeName.'.show')])
                           href="{{ route($routeName) }}" @if (request()->routeIs($routeName, $routeName.'.show')) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('staff.inventory*')])
                       href="{{ route('staff.inventory') }}" @if (request()->routeIs('staff.inventory')) aria-current="page" @endif>
                        Inventory
                    </a>
                    <a @class(['portal-nav__link', 'is-active' => request()->routeIs('walk-in.*')])
                       href="{{ route('walk-in.checkout') }}" @if (request()->routeIs('walk-in.*')) aria-current="page" @endif>
                        Walk-in checkout
                    </a>
                    <a class="portal-nav__link" href="{{ route('storefront.home') }}">View storefront</a>
                </nav>
                <form class="portal-header__signout portal-header__signout--desktop" method="POST" action="{{ route('staff.logout') }}">
                    @csrf
                    <button class="portal-button portal-button--quiet" type="submit">Sign out</button>
                </form>
                <details class="portal-mobile-nav">
                    <summary aria-label="Open outlet staff navigation"><span aria-hidden="true">☰</span><span>Menu</span></summary>
                    <nav class="portal-mobile-nav__panel" aria-label="Outlet staff navigation">
                        <a href="{{ route('staff.dashboard') }}">Dashboard</a>
                        @foreach ($staffReadLinks as $routeName => $label)
                            <a href="{{ route($routeName) }}" @if (request()->routeIs($routeName, $routeName.'.show')) aria-current="page" @endif>{{ $label }}</a>
                        @endforeach
                        <a href="{{ route('staff.inventory') }}">Inventory</a>
                        <a href="{{ route('walk-in.checkout') }}">Walk-in checkout</a>
                        <a href="{{ route('storefront.home') }}">View storefront</a>
                        <form method="POST" action="{{ route('staff.logout') }}">
                            @csrf
                            <button class="portal-button portal-button--quiet" type="submit">Sign out</button>
                        </form>
                    </nav>
                </details>
            @elseif ($currentUser?->role === 'SUPPLIER')
                <nav class="portal-nav" aria-label="Supplier navigation">
                    <a class="portal-nav__link" href="{{ route('supplier.offers') }}" @if (request()->routeIs('supplier.offers')) aria-current="page" @endif>Offers</a>
                    <a class="portal-nav__link" href="{{ route('supplier.assignments') }}">Assignments</a>
                    <a class="portal-nav__link" href="{{ route('supplier.purchases') }}" @if (request()->routeIs('supplier.purchases')) aria-current="page" @endif>Purchase history</a>
                </nav>
                <form class="portal-header__signout portal-header__signout--desktop" method="POST" action="{{ route('supplier.logout') }}">
                    @csrf
                    <button class="portal-button portal-button--quiet" type="submit">Sign out</button>
                </form>
                <details class="portal-mobile-nav">
                    <summary aria-label="Open supplier navigation">Menu</summary>
                    <nav class="portal-mobile-nav__panel" aria-label="Supplier navigation">
                        <a href="{{ route('supplier.offers') }}">Offers</a>
                        <a href="{{ route('supplier.assignments') }}">Assignments</a>
                        <a href="{{ route('supplier.purchases') }}">Purchase history</a>
                        <form method="POST" action="{{ route('supplier.logout') }}">
                            @csrf
                            <button class="portal-button portal-button--quiet" type="submit">Sign out</button>
                        </form>
                    </nav>
                </details>
            @else
                <span class="portal-header__context">Internal sign-in</span>
            @endif
        </div>
    </header>

    <main id="portal-main" class="portal-main">
        <div class="portal-main__inner">
            @hasSection('page-title')
                <header class="portal-page-heading">
                    @hasSection('page-eyebrow')
                        <p class="portal-eyebrow">@yield('page-eyebrow')</p>
                    @endif
                    <h1>@yield('page-title')</h1>
                    @hasSection('page-description')
                        <p class="portal-page-heading__description">@yield('page-description')</p>
                    @endif
                </header>
            @endif

            <x-internal.feedback />
            @yield('content')
        </div>
    </main>

    <footer class="portal-footer">
        <span>Made for the people behind the counter.</span>
        <span class="portal-footer__mark" aria-hidden="true">✳</span>
    </footer>
</body>
</html>
