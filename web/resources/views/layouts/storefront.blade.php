@php($brandName = config('app.name') === 'Laravel' ? 'The Flour Room' : config('app.name'))
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f0e7">
    <meta name="description" content="Browse the bakery menu and place an order.">
    <title>{{ $title }} — {{ $brandName }}</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,500;12..96,600;12..96,700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&display=swap" rel="stylesheet">
    @vite(['resources/css/storefront-home.css', 'resources/css/storefront-shopping.css', 'resources/js/storefront-shopping.js'])
</head>
<body class="storefront-home storefront-shopping">
    <a class="skip-link" href="#main-content">Skip to content</a>

    <header class="site-header">
        <a class="wordmark" href="{{ route('storefront.home') }}" aria-label="{{ $brandName }} home">
            <span class="wordmark-mark" aria-hidden="true">f.</span>
            <span>{{ $brandName }}</span>
        </a>

        <nav class="desktop-nav" aria-label="Main navigation">
            <a href="{{ route('catalog.index') }}">Menu</a>
            <a class="cart-link" href="{{ route('catalog.cart') }}">
                Cart <span class="cart-count" aria-label="{{ $cartCount }} items in cart">{{ $cartCount }}</span>
            </a>
            @if (auth()->user()?->role === 'CUSTOMER')
                <a href="{{ route('customer.profile') }}">My account</a>
            @elseif (! auth()->check())
                <a href="{{ route('customer.login') }}">Sign in</a>
            @endif
        </nav>

        <details class="mobile-nav">
            <summary aria-label="Toggle navigation menu">
                <span class="menu-icon" aria-hidden="true"><i></i><i></i></span>
                <span class="sr-only">Menu</span>
            </summary>
            <nav class="mobile-menu" aria-label="Mobile navigation">
                <a href="{{ route('catalog.index') }}">Menu <span aria-hidden="true">↗</span></a>
                <a href="{{ route('catalog.cart') }}">Cart <span class="mobile-cart-count">{{ $cartCount }}</span></a>
                @if (auth()->user()?->role === 'CUSTOMER')
                    <a href="{{ route('customer.profile') }}">My account <span aria-hidden="true">↗</span></a>
                @elseif (! auth()->check())
                    <a href="{{ route('customer.login') }}">Sign in <span aria-hidden="true">↗</span></a>
                @endif
            </nav>
        </details>
    </header>

    <main id="main-content" class="store-page">
        <x-storefront.feedback />
        @yield('content')
    </main>

    <footer class="site-footer store-footer">
        <a class="wordmark footer-wordmark" href="{{ route('storefront.home') }}">
            <span class="wordmark-mark" aria-hidden="true">f.</span>
            <span>{{ $brandName }}</span>
        </a>
        <p>Something good, made to be shared.</p>
        <nav aria-label="Footer navigation">
            <a href="{{ route('catalog.index') }}">Menu</a>
            <a href="{{ route('catalog.cart') }}">Cart</a>
            <a href="{{ route('customer.login') }}">Customer sign in</a>
            <a href="{{ route('staff.login') }}">Staff sign in</a>
        </nav>
        <span class="footer-endmark" aria-hidden="true">✳</span>
    </footer>
</body>
</html>
