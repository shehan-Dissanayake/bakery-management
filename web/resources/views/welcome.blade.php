<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f5f0e7">
    <meta name="description" content="A little warmth from the bakery. Browse the current menu and find something to share.">
    <title>{{ $brandName }} — A little warmth from the bakery</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="preconnect" href="https://images.unsplash.com">
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,400;12..96,500;12..96,600;12..96,700&family=Playfair+Display:ital,wght@0,500;0,600;0,700;1,500;1,600&display=swap" rel="stylesheet">
    @vite(['resources/css/storefront-home.css', 'resources/js/storefront-home.js'])
</head>
<body class="storefront-home">
    <a class="skip-link" href="#main-content">Skip to content</a>

    <header class="site-header">
        <a class="wordmark" href="{{ route('storefront.home') }}" aria-label="{{ $brandName }} home">
            <span class="wordmark-mark" aria-hidden="true">f.</span>
            <span>{{ $brandName }}</span>
        </a>

        <nav class="desktop-nav" aria-label="Main navigation">
            <a href="{{ route('catalog.index') }}">Menu</a>
            <a href="#dine-with-us">Dine with us</a>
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
                <a href="#dine-with-us">Dine with us <span aria-hidden="true">↓</span></a>
                <a href="{{ route('catalog.cart') }}">Cart <span class="mobile-cart-count">{{ $cartCount }}</span></a>
                @if (auth()->user()?->role === 'CUSTOMER')
                    <a href="{{ route('customer.profile') }}">My account <span aria-hidden="true">↗</span></a>
                @elseif (! auth()->check())
                    <a href="{{ route('customer.login') }}">Sign in <span aria-hidden="true">↗</span></a>
                @endif
            </nav>
        </details>
    </header>

    <main id="main-content">
        <section class="hero" aria-labelledby="hero-title" data-hero>
            <div class="hero-stage">
                <div class="hero-copy">
                    <p class="eyebrow"><span class="eyebrow-dot"></span> A little warmth from the bakery</p>
                    <h1 id="hero-title">Something warm<br>is <em>waiting.</em></h1>
                    <p class="hero-description">Find a fresh favourite, take the long way round, and bring something good to the table.</p>
                    <a class="button button-dark hero-cta" href="{{ route('catalog.index') }}">
                        Browse the menu <span class="button-arrow" aria-hidden="true">↗</span>
                    </a>
                    <a class="hero-scroll" href="#from-the-bakery">Take a look around</a>
                </div>

                <div class="hero-collage">
                    <img class="hero-card hero-card--bread" src="{{ asset('flour-room-hero/bread-basket.webp') }}"
                         alt="Assorted sourdough loaves in a bakery basket" width="760" height="900" fetchpriority="high">
                    <img class="hero-card hero-card--rolls" src="{{ asset('flour-room-hero/cinnamon-rolls.webp') }}"
                         alt="Freshly baked cinnamon rolls" width="690" height="580" decoding="async">
                    <img class="hero-card hero-card--detail" src="{{ asset('flour-room-hero/croissant-detail.webp') }}"
                         alt="Golden croissant layers topped with sesame seeds" width="880" height="660" decoding="async">
                    <img class="hero-card hero-card--crust" src="{{ asset('flour-room-hero/sourdough-crust.webp') }}"
                         alt="" width="620" height="460" loading="lazy" decoding="async">
                    <img class="hero-card hero-card--baker" src="{{ asset('flour-room-hero/baker-at-work.webp') }}"
                         alt="A baker shaping dough on a workbench" width="900" height="1260" loading="lazy" decoding="async">
                </div>
            </div>
        </section>

        <section class="hero-finale" aria-labelledby="quality-title" data-hero-slideshow>
            <h2 id="quality-title">High Quality Standards</h2>
            <div class="hero-finale-photos">
                <img src="{{ asset('flour-room-hero/croissant-finale.webp') }}"
                     alt="A golden butter croissant" width="1000" height="660" loading="lazy" decoding="async">
                <img src="{{ asset('flour-room-hero/pastry-finale.webp') }}"
                     alt="A single golden pastry with delicate layers" width="1440" height="960" loading="lazy" decoding="async" hidden>
                <img src="{{ asset('flour-room-hero/plated-pastry.webp') }}"
                     alt="A glossy baked croissant on a white plate" width="1000" height="660" loading="lazy" decoding="async" hidden>
            </div>
        </section>

        <section class="editorial-section" id="from-the-bakery" aria-labelledby="bakery-title">
            <div class="section-heading reveal">
                <div>
                    <p class="eyebrow"><span class="eyebrow-number">01</span> A good place to begin</p>
                    <h2 id="bakery-title">From the<br><em>bakery.</em></h2>
                </div>
                <p class="section-intro">A few frames from a slower kind of morning. Then, a look at what’s actually on our menu today.</p>
            </div>

            <div class="editorial-layout">
                <div class="photo-story" aria-label="Bakery photography">
                    <figure class="editorial-photo editorial-photo-main reveal">
                        <img
                            src="https://images.unsplash.com/photo-1555507036-ab1f4038808a?auto=format&amp;fit=crop&amp;w=1050&amp;q=82"
                            alt="A close view of pastries cooling on a baking tray"
                            width="1050"
                            height="1220"
                            loading="lazy"
                            decoding="async"
                        >
                        <figcaption><span>Kitchen notes</span><span>01</span></figcaption>
                    </figure>
                    <figure class="editorial-photo editorial-photo-small reveal">
                        <img
                            src="https://images.unsplash.com/photo-1517433670267-08bbd4be890f?auto=format&amp;fit=crop&amp;w=760&amp;q=80"
                            alt="Freshly baked bread on a rustic wooden surface"
                            width="760"
                            height="860"
                            loading="lazy"
                            decoding="async"
                        >
                        <figcaption><span>Warm things</span><span>02</span></figcaption>
                    </figure>
                    <p class="photo-credit">Bakery photography via <a href="https://unsplash.com/license" target="_blank" rel="noreferrer">Unsplash</a></p>
                </div>

                <div class="menu-preview reveal">
                    <div class="menu-preview-heading">
                        <p class="eyebrow"><span class="eyebrow-number">02</span> On the menu</p>
                        <span class="menu-live-mark"><span></span> Current selection</span>
                    </div>
                    @if ($items->isEmpty())
                        <div class="catalog-empty">
                            <span class="empty-star" aria-hidden="true">✳</span>
                            <h3>The next good thing is on its way.</h3>
                            <p>There aren’t any priced items to show just yet. Check back soon, or browse the menu for the latest.</p>
                            <a class="text-link" href="{{ route('catalog.index') }}">Visit the menu <span aria-hidden="true">↗</span></a>
                        </div>
                    @else
                        <ul class="menu-list">
                            @foreach ($items as $item)
                                <li class="menu-item">
                                    <div class="menu-item-number" aria-hidden="true">0{{ $loop->iteration }}</div>
                                    <div class="menu-item-details">
                                        <h3>{{ $item->name }}</h3>
                                        <p>{{ $item->formatted_weight }} g</p>
                                    </div>
                                    <p class="menu-item-price">Rs. {{ number_format((float) $item->unit_price, 2) }}</p>
                                </li>
                            @endforeach
                        </ul>
                        <a class="button button-outline menu-cta" href="{{ route('catalog.index') }}">
                            Explore the full menu <span class="button-arrow" aria-hidden="true">↗</span>
                        </a>
                    @endif
                    <p class="price-note">Current items and prices, just as listed in the menu.</p>
                </div>
            </div>
        </section>

        <section class="dine-section" id="dine-with-us" aria-labelledby="dine-title">
            <div class="dine-image-wrap reveal">
                <img
                    src="https://images.unsplash.com/photo-1554118811-1e0d58224f24?auto=format&amp;fit=crop&amp;w=1500&amp;q=82"
                    alt="A welcoming cafe interior with tables ready for guests"
                    width="1500"
                    height="1050"
                    loading="lazy"
                    decoding="async"
                >
                <span class="dine-image-label">A seat at the table</span>
            </div>
            <div class="dine-copy reveal">
                <p class="eyebrow"><span class="eyebrow-number">03</span> Stay a little</p>
                <h2 id="dine-title">Dine with<br><em>us.</em></h2>
                <p>Coming by for a bite? Our team will help find a table when you arrive. No advance booking needed here—just come as you are.</p>
                <a class="text-link" href="{{ route('catalog.index') }}">See what’s baking <span aria-hidden="true">↗</span></a>
                <span class="dine-flourish" aria-hidden="true">f.</span>
            </div>
        </section>

        <section class="closing-note" aria-label="A note from the bakery">
            <p class="eyebrow">Good things take a little time</p>
            <p class="closing-line">Come for the <em>crumbs.</em><br>Stay for the feeling.</p>
            <a class="button button-cherry" href="{{ route('catalog.index') }}">
                Find your favourite <span class="button-arrow" aria-hidden="true">↗</span>
            </a>
        </section>
    </main>

    <footer class="site-footer">
        <a class="wordmark footer-wordmark" href="{{ route('storefront.home') }}">
            <span class="wordmark-mark" aria-hidden="true">f.</span>
            <span>{{ $brandName }}</span>
        </a>
        <p>Something good, made to be shared.</p>
        <nav aria-label="Footer navigation">
            <a href="{{ route('catalog.index') }}">Menu</a>
            <a href="{{ route('catalog.cart') }}">Cart</a>
            <a href="{{ route('customer.login') }}">Customer sign in</a>
        </nav>
        <a class="photo-credit footer-credit" href="https://unsplash.com/license" target="_blank" rel="noreferrer">Photography via Unsplash</a>
        <span class="footer-endmark" aria-hidden="true">✳</span>
    </footer>
</body>
</html>
