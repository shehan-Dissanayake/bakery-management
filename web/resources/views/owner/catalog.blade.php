@extends('layouts.internal')

@section('title', $canManage ? 'Catalog management' : 'Catalog')
@section('page-title', $canManage ? 'Catalog management' : 'Catalog')
@section('page-description', $canManage ? 'Create products and variants, and manage customer selling prices.' : 'View products, variants, and current selling prices.')

@section('content')
    <div class="portal-stack">
        @if ($canManage)
            <section class="portal-panel">
                <h2>Create a product</h2>
                <form class="portal-form portal-form--grid" method="POST" action="{{ route('owner.catalog.products.store') }}">
                    @csrf
                    <div class="portal-field portal-field--wide">
                        <label for="product-name">Product name</label>
                        <input id="product-name" type="text" name="name" maxlength="150"
                               value="{{ old('name') }}" required>
                    </div>
                    <div class="portal-field portal-field--wide">
                        <label for="product-description">Description (optional)</label>
                        <textarea id="product-description" name="description" maxlength="5000">{{ old('description') }}</textarea>
                    </div>
                    <div class="portal-form__actions portal-field--wide">
                        <button class="portal-button" type="submit">Create product</button>
                    </div>
                </form>
            </section>

            <section class="portal-panel">
                <h2>Add a variant and its selling price</h2>
                @if ($products->isEmpty())
                    <p>Create a product before adding a variant.</p>
                @else
                    <form class="portal-form portal-form--grid" method="POST" action="{{ route('owner.catalog.variants.store') }}">
                        @csrf
                        <div class="portal-field">
                            <label for="variant-product">Product</label>
                            <select id="variant-product" name="product_id" required>
                                <option value="">Choose a product</option>
                                @foreach ($products as $product)
                                    <option value="{{ $product->product_id }}"
                                        @selected((string) old('product_id') === (string) $product->product_id)>
                                        {{ $product->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="portal-field">
                            <label for="variant-weight">Weight (g)</label>
                            <input id="variant-weight" type="number" name="weight_grams"
                                   min="0.001" max="9999999.999" step="0.001"
                                   value="{{ old('weight_grams') }}" required>
                        </div>
                        <div class="portal-field">
                            <label for="variant-sku">SKU</label>
                            <input id="variant-sku" type="text" name="sku" maxlength="64"
                                   value="{{ old('sku') }}" required>
                        </div>
                        <div class="portal-field">
                            <label for="variant-price">Customer selling price (Rs.)</label>
                            <input id="variant-price" type="number" name="unit_price"
                                   min="0.01" max="9999999999.99" step="0.01"
                                   value="{{ old('unit_price') }}" required>
                        </div>
                        <div class="portal-form__actions portal-field--wide">
                            <button class="portal-button" type="submit">Add variant</button>
                        </div>
                    </form>
                @endif
            </section>
        @endif

        <section class="portal-panel">
            <h2>Products and variants</h2>
            @if ($variants->isEmpty())
                <p>No active product variants are available.</p>
            @else
                <div class="portal-table-wrap" role="region" aria-label="Products and variants" tabindex="0">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Product</th>
                                <th scope="col">Weight</th>
                                <th scope="col">SKU</th>
                                <th scope="col">Current selling price</th>
                                @if ($canManage)
                                    <th scope="col">Set a new selling price</th>
                                @endif

                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($variants as $variant)
                                <tr>
                                    <td>{{ $variant->product_name }}</td>
                                    <td>{{ $variant->formatted_weight }} g</td>
                                    <td>{{ $variant->sku }}</td>
                                    <td>
                                        @if ($variant->formatted_unit_price === null)
                                            No effective price
                                        @else
                                            <strong>Rs. {{ $variant->formatted_unit_price }}</strong>
                                            <br>
                                            <small class="portal-field__hint">Effective {{ $variant->effective_from }}</small>
                                        @endif
                                    </td>
                                    @if ($canManage)
                                        <td>
                                            <a class="portal-link" href="{{ route('owner.price-history', ['variant_id' => $variant->variant_id, 'category' => 'retail']) }}">Price history</a>
                                            <form method="POST"
                                                  action="{{ route('owner.catalog.variants.price.store', ['variant_id' => $variant->variant_id]) }}">
                                                @csrf
                                                <div class="portal-field">
                                                    <label for="price-{{ $variant->variant_id }}">Selling price (Rs.)</label>
                                                    <input id="price-{{ $variant->variant_id }}" type="number" name="unit_price"
                                                           aria-label="Selling price (Rs.) for {{ $variant->sku }}"
                                                           min="0.01" max="9999999999.99" step="0.01"
                                                           required>
                                                </div>
                                                <button class="portal-button" type="submit">Save new price</button>
                                            </form>
                                        </td>
                                    @endif

                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        @if ($canManage)
            <section class="portal-panel">
                <h2>Manage products</h2>
                @if ($menuVisibilityAvailable)
                    <p>Hide a product to remove all its variants from the customer menu and keep its records.</p>
                @else
                    <p>Menu visibility controls require the database migration.</p>
                @endif
                @if ($managedProducts->isEmpty())
                    <p>No products have been created.</p>
                @else
                    <div class="portal-table-wrap" role="region" aria-label="Manage products" tabindex="0">
                        <table class="portal-table">
                            <thead>
                                <tr>
                                    <th scope="col">Product</th>
                                    <th scope="col">Menu visibility</th>
                                    <th scope="col">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($managedProducts as $product)
                                    <tr>
                                        <td>{{ $product->name }}</td>
                                        <td>
                                            <span @class(['portal-status', 'portal-status--active' => $product->is_active && $product->is_on_menu])>
                                                {{ ! $product->is_active ? 'Inactive' : ($product->is_on_menu ? 'Enabled on menu' : 'Hidden from menu') }}
                                            </span>
                                        </td>
                                        <td>
                                            @if ($menuVisibilityAvailable && $product->is_active)
                                                <form method="POST" action="{{ route('owner.catalog.products.menu', $product->product_id) }}">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="is_on_menu" value="{{ $product->is_on_menu ? '0' : '1' }}">
                                                    <button class="portal-button" type="submit">
                                                        {{ $product->is_on_menu ? 'Hide from menu' : 'Show on menu' }}
                                                    </button>
                                                </form>
                                            @endif
                                            <details class="portal-space-top">
                                                <summary class="portal-button portal-button--danger" aria-label="Delete {{ $product->name }}">Delete product</summary>
                                                <p>Permanent deletion removes the product, its variants, and its prices. Products linked to other records can only be hidden.</p>
                                                <form method="POST" action="{{ route('owner.catalog.products.destroy', $product->product_id) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="portal-button portal-button--danger" type="submit">Delete permanently</button>
                                                </form>
                                            </details>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        @endif

    </div>
@endsection
