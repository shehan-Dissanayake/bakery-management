@extends('layouts.internal')

@section('title', 'Delivery settings')
@section('page-title', 'Delivery settings')

@section('content')
    <div class="portal-stack">
        <section class="portal-panel">
            <div class="portal-panel__heading">
                <h2>Delivery methods</h2>
                <a class="portal-button portal-button--quiet" href="{{ route('owner.delivery') }}#delivery-editor">Add delivery method</a>
            </div>
            <p>A delivery method appears at checkout when it is active and assigned to every variant in the cart.</p>
            @if ($methods->isEmpty())
                <p>No delivery methods configured.</p>
            @else
                <div class="portal-table-wrap">
                    <table class="portal-table">
                        <thead><tr><th scope="col">Method</th><th scope="col">Charge per order</th><th scope="col">Compatible variants</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                        <tbody>
                            @foreach ($methods as $method)
                                @php($assigned = $assignments->get($method->id, collect()))
                                <tr>
                                    <td><strong>{{ $method->name }}</strong><br>{{ $method->description }}</td>
                                    <td>Rs. {{ number_format($method->price_minor / 100, 2) }}</td>
                                    <td>{{ $assigned->count() }} {{ Str::plural('variant', $assigned->count()) }}</td>
                                    <td>{{ $method->is_active ? 'Active' : 'Inactive' }}</td>
                                    <td><a href="{{ route('owner.delivery', ['edit' => $method->id]) }}#delivery-editor">Manage</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <section class="portal-panel" id="delivery-editor">
            <h2>{{ $editing ? 'Edit delivery method' : 'Add delivery method' }}</h2>
            <form class="portal-form portal-form--grid" method="POST"
                  action="{{ $editing ? route('owner.delivery.update', $editing->id) : route('owner.delivery.store') }}">
                @csrf
                @if ($editing) @method('PATCH') @endif
                <div class="portal-field">
                    <label for="delivery-name">Name</label>
                    <input id="delivery-name" name="name" maxlength="120" value="{{ old('name', $editing?->name) }}" required>
                </div>
                <div class="portal-field">
                    <label for="delivery-price">Fixed charge per order (Rs.)</label>
                    <input id="delivery-price" name="price" type="number" min="0" max="999999.99" step="0.01" required
                           value="{{ old('price', $editing ? number_format($editing->price_minor / 100, 2, '.', '') : '') }}">
                </div>
                <div class="portal-field portal-field--wide">
                    <label for="delivery-description">Description</label>
                    <textarea id="delivery-description" name="description" maxlength="500" rows="3">{{ old('description', $editing?->description) }}</textarea>
                </div>
                <div class="portal-field">
                    <label for="delivery-active">Status</label>
                    <select id="delivery-active" name="is_active">
                        <option value="0" @selected(! (bool) old('is_active', $editing?->is_active))>Inactive</option>
                        <option value="1" @selected((bool) old('is_active', $editing?->is_active))>Active</option>
                    </select>
                </div>
                <fieldset class="portal-field--wide packaging-compatibility">
                    <legend>Compatible variants</legend>
                    <input type="hidden" name="assignment_form" value="1">
                    @php($chosen = old('assignment_form') ? (array) old('variants', []) : $assignments->get($editing?->id, collect())->pluck('variant_id')->all())
                    <div class="portal-field packaging-search" hidden>
                        <label for="delivery-variant-search">Search by name, weight, or SKU</label>
                        <input id="delivery-variant-search" type="search">
                    </div>
                    <p id="delivery-no-match" hidden>No variants match your search.</p>
                    @foreach ($variants as $variant)
                        <div class="packaging-variant">
                            <label>
                                <input type="checkbox" name="variants[]" value="{{ $variant->variant_id }}" @checked(in_array($variant->variant_id, $chosen))>
                                {{ $variant->name }} · {{ (float) $variant->weight_grams }} g · {{ $variant->sku }}
                            </label>
                        </div>
                    @endforeach
                </fieldset>
                <div class="portal-form__actions portal-field--wide"><button class="portal-button" type="submit">Save delivery method</button></div>
            </form>
        </section>
    </div>
@endsection

@push('portal-assets')
    <script type="module">
        const search = document.querySelector('#delivery-variant-search');
        const variants = [...document.querySelectorAll('.packaging-variant')];
        search.closest('.packaging-search').hidden = false;
        search.addEventListener('input', () => {
            const term = search.value.trim().toLocaleLowerCase();
            for (const variant of variants) {
                variant.hidden = !variant.textContent.toLocaleLowerCase().includes(term);
            }
            document.querySelector('#delivery-no-match').hidden = variants.some((variant) => !variant.hidden);
        });
    </script>
@endpush
