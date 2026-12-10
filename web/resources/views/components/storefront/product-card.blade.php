<article class="product-card reveal" style="--card-index: {{ $index }}">
    <div class="product-card__summary">
        <div>
            <h2>{{ $item->name }}</h2>
            <p class="product-card__weight">{{ $item->formatted_weight }} g</p>
            <p class="product-card__price">Rs. {{ number_format((float) $item->unit_price, 2) }}</p>
        </div>
        <img class="product-card__photo" src="{{ asset($item->photo) }}" alt=""
             width="800" height="520" @if ($index >= 3) loading="lazy" @endif decoding="async">
    </div>
    <form class="product-card__form" method="POST" action="{{ route('catalog.cart.add') }}" data-add-to-cart>
        @csrf
        <input type="hidden" name="variant_id" value="{{ $item->variant_id }}">
        <label for="catalog-quantity-{{ $item->variant_id }}">Quantity</label>
        <div class="product-card__actions">
            <input id="catalog-quantity-{{ $item->variant_id }}" type="number" name="quantity"
                   min="1" max="100" value="1" required>
            <button class="store-button store-button--dark" type="submit"
                    aria-label="Add {{ $item->name }}, {{ $item->formatted_weight }} grams, to cart">
                Add to cart <span aria-hidden="true">+</span>
            </button>
        </div>
        <p class="product-card__feedback" role="status" aria-atomic="true" data-cart-feedback></p>
    </form>
</article>
