@props(['brandName'])

<footer class="site-footer" style="--footer-photo: url('{{ asset('flour-room-hero/baker-at-work.webp') }}')">
    <div class="site-footer__main">
        <div class="site-footer__brand">
            <a class="wordmark" href="{{ route('storefront.home') }}">
                <span class="wordmark-mark" aria-hidden="true">f.</span>
                <span>{{ $brandName }}</span>
            </a>
            <p>Something good, made to be shared.</p>
        </div>

        <div>
            <h2>Find the bakery</h2>
            <address>24 Sample Lane<br>Colombo 07, Sri Lanka</address>
        </div>

        <div class="site-footer__contact">
            <h2>Contact</h2>
            <p>hello@flourroom.example<br>+94 11 000 0000</p>
            <small>Sample contact and address details</small>
        </div>
    </div>

    <div class="site-footer__bottom">
        <nav aria-label="Footer navigation">
            <a href="{{ route('catalog.index') }}">Menu</a>
            <a href="{{ route('catalog.cart') }}">Cart</a>
            <a href="{{ route('customer.login') }}">Customer sign in</a>
        </nav>
        <p>Powered by <strong>G SENTRY</strong></p>
    </div>
</footer>
