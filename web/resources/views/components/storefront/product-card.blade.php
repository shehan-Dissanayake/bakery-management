<article class="product-card reveal" style="--card-index: {{ $index }}">
    <div class="product-card__topline">
        <span class="product-card__mark" aria-hidden="true">✳</span>
        <span>Fresh from the menu</span>
    </div>
    <h2>{{ $item->name }}</h2>
    <p class="product-card__weight">{{ $item->formatted_weight }} g</p>
    <p class="product-card__price">Rs. {{ number_format((float) $item->unit_price, 2) }}</p>
    <form class="product-card__form" method="POST" action="{{ route('catalog.cart.add') }}">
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
    </form>
</article>
