<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Catalog management</title>
</head>
<body>
    <main>
        <h1>Catalog management</h1>

        <p><a href="{{ route('owner.orders') }}">Customer orders</a></p>
        <p><a href="{{ route('owner.inventory') }}">Outlet inventory</a></p>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <section>
            <h2>Create a product</h2>
            <form method="POST" action="{{ route('owner.catalog.products.store') }}">
                @csrf
                <p>
                    <label for="product-name">Product name</label>
                    <input id="product-name" type="text" name="name" maxlength="150"
                           value="{{ old('name') }}" required>
                </p>
                <p>
                    <label for="product-description">Description (optional)</label>
                    <textarea id="product-description" name="description" maxlength="5000">{{ old('description') }}</textarea>
                </p>
                <button type="submit">Create product</button>
            </form>
        </section>

        <section>
            <h2>Add a variant and its selling price</h2>
            @if ($products->isEmpty())
                <p>Create a product before adding a variant.</p>
            @else
                <form method="POST" action="{{ route('owner.catalog.variants.store') }}">
                    @csrf
                    <p>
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
                    </p>
                    <p>
                        <label for="variant-weight">Weight (g)</label>
                        <input id="variant-weight" type="number" name="weight_grams"
                               min="0.001" max="9999999.999" step="0.001"
                               value="{{ old('weight_grams') }}" required>
                    </p>
                    <p>
                        <label for="variant-sku">SKU</label>
                        <input id="variant-sku" type="text" name="sku" maxlength="64"
                               value="{{ old('sku') }}" required>
                    </p>
                    <p>
                        <label for="variant-price">Customer selling price (Rs.)</label>
                        <input id="variant-price" type="number" name="unit_price"
                               min="0.01" max="9999999999.99" step="0.01"
                               value="{{ old('unit_price') }}" required>
                    </p>
                    <button type="submit">Add variant</button>
                </form>
            @endif
        </section>

        <section>
            <h2>Products and variants</h2>
            @if ($variants->isEmpty())
                <p>No active product variants are available.</p>
            @else
                <table>
                    <thead>
                        <tr>
                            <th scope="col">Product</th>
                            <th scope="col">Weight</th>
                            <th scope="col">SKU</th>
                            <th scope="col">Current selling price</th>
                            <th scope="col">Set a new selling price</th>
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
                                        Rs. {{ $variant->formatted_unit_price }}
                                        <br>
                                        Effective {{ $variant->effective_from }}
                                    @endif
                                </td>
                                <td>
                                    <form method="POST"
                                          action="{{ route('owner.catalog.variants.price.store', ['variant_id' => $variant->variant_id]) }}">
                                        @csrf
                                        <label>
                                            Selling price (Rs.)
                                            <input type="number" name="unit_price"
                                                   min="0.01" max="9999999999.99" step="0.01"
                                                   required>
                                        </label>
                                        <button type="submit">Save new price</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        <form method="POST" action="{{ route('owner.logout') }}">
            @csrf
            <button type="submit">Sign out</button>
        </form>
    </main>
</body>
</html>
