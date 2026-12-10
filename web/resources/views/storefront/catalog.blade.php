@extends('layouts.storefront', ['title' => 'The menu'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="menu-title">
        <p class="eyebrow"><span class="eyebrow-number">01</span> A good place to begin</p>
        <div class="store-intro__row">
            <div>
                <h1 id="menu-title">On the <em>menu.</em></h1>
                <p class="store-intro__copy">The current bakery selection, in the sizes and prices available today.</p>
            </div>
            <a class="store-text-link" href="{{ route('catalog.cart') }}" data-cart-link>
                View your cart <span class="cart-count">{{ $cartCount }}</span>
            </a>
        </div>
    </section>

    @if ($items->isEmpty())
        <section class="store-empty reveal">
            <span class="store-empty__mark" aria-hidden="true">✳</span>
            <h2>The next good thing is on its way.</h2>
            <p>There aren’t any priced items to show just yet. Check back soon.</p>
            <a class="store-button store-button--outline" href="{{ route('storefront.home') }}">Back to the bakery</a>
        </section>
    @else
        <section class="product-grid" aria-label="Available bakery products">
            @foreach ($items as $item)
                <x-storefront.product-card :item="$item" :index="$loop->index" />
            @endforeach
        </section>
        <p class="product-photo-note">Menu photos are illustrative.</p>

        <nav class="store-pagination" aria-label="Catalog pages">
            {{ $items->links() }}
        </nav>
    @endif
@endsection
