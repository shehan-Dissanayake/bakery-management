@extends('layouts.internal')

@section('title', 'Packaging management')
@section('page-title', 'Packaging management')

@section('content')
    <div class="portal-stack">
        <section class="portal-panel" aria-label="Packaging options">
            <div class="portal-panel__heading">
                <h2>Packaging options</h2>
                <a class="portal-button portal-button--quiet" href="{{ route('owner.packaging') }}#packaging-editor">Add packaging</a>
            </div>
            <p>Free standard packaging is always available. Customers see an added option only when it is active and assigned to the exact variant on the online menu.</p>
            @if ($options->isNotEmpty())
                <div class="portal-table-wrap">
                    <table class="portal-table">
                        <thead><tr><th scope="col">Name</th><th scope="col">Type</th><th scope="col">Price per box</th><th scope="col">Default capacity</th><th scope="col">Eligible variants</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                        <tbody>
                            @foreach ($options as $option)
                                <tr>
                                    <th scope="row">{{ $option->name }}</th><td>{{ ucfirst(strtolower($option->kind)) }}</td>
                                    <td>Rs. {{ number_format($option->price_minor / 100, 2) }}</td><td>{{ $option->capacity }}</td>
                                    <td>
                                        @forelse ($assignments->get($option->id, collect()) as $assignment)
                                            @php($variant = $variants->get($assignment->variant_id))
                                            <div>{{ $variant->name }} · {{ (float) $variant->weight_grams }} g · {{ $variant->sku }}
                                                @if ($assignment->capacity !== null)<small> · {{ $assignment->capacity }} per box</small>@endif
                                                @if (! $variant->is_active || ! $variant->is_on_menu)<small> · Off menu</small>@endif
                                            </div>
                                        @empty
                                            <small>No variants assigned. Hidden at checkout.</small>
                                        @endforelse
                                    </td>
                                    <td>{{ $option->is_active ? 'Active' : 'Inactive' }}</td>
                                    <td><a href="{{ route('owner.packaging', ['edit' => $option->id]) }}#packaging-editor">Edit</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <p>No additional packaging configured. Add an option and assign its eligible variants below.</p>
            @endif
        </section>

        <section class="portal-panel" id="packaging-editor">
            <h2>{{ $editing ? 'Edit packaging' : 'Add packaging' }}</h2>
            <form class="portal-form portal-form--grid" method="POST"
                  action="{{ $editing ? route('owner.packaging.update', $editing->id) : route('owner.packaging.store') }}">
                @csrf
                @if ($editing) @method('PATCH') @endif
                <div class="portal-field">
                    <label for="packaging-name">Name</label>
                    <input id="packaging-name" name="name" maxlength="120" value="{{ old('name', $editing?->name) }}" required>
                </div>
                <div class="portal-field">
                    <label for="packaging-kind">Type</label>
                    <select id="packaging-kind" name="kind" required>
                        @foreach (['STANDARD' => 'Standard', 'INDIVIDUAL' => 'Individual', 'BULK' => 'Bulk'] as $kind => $label)
                            <option value="{{ $kind }}" @selected(old('kind', $editing?->kind) === $kind)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="portal-field">
                    <label for="packaging-price">Price per box (Rs.)</label>
                    <input id="packaging-price" name="price" type="number" min="0" max="999999.99" step="0.01"
                           value="{{ old('price', $editing ? number_format($editing->price_minor / 100, 2, '.', '') : '') }}" required>
                    <small>Standard packaging must cost Rs. 0.00.</small>
                </div>
                <div class="portal-field">
                    <label for="packaging-capacity">Default items per box</label>
                    <input id="packaging-capacity" name="capacity" type="number" min="1" max="65535" value="{{ old('capacity', $editing?->capacity) }}" required>
                </div>
                <div class="portal-field">
                    <label for="packaging-active">Status</label>
                    <select id="packaging-active" name="is_active">
                        <option value="0" @selected(! (bool) old('is_active', $editing?->is_active ?? false))>Inactive</option>
                        <option value="1" @selected((bool) old('is_active', $editing?->is_active ?? false))>Active</option>
                    </select>
                </div>
                <fieldset class="portal-field--wide packaging-compatibility">
                    <legend>Compatible variants</legend>
                    <p>Select the products that fit. Leave a capacity blank to use the default.</p>
                    <input type="hidden" name="assignment_form" value="1">
                    @php($chosen = old('assignment_form') ? (array) old('variants', []) : $compatibility->keys()->all())
                    <div class="portal-field packaging-search" hidden>
                        <label for="packaging-variant-search">Find variants by product name, weight, or SKU</label>
                        <input id="packaging-variant-search" type="search">
                    </div>
                    <p id="packaging-no-match" hidden>No variants match your search.</p>
                    @foreach ($variants as $variant)
                        <div class="packaging-variant">
                            <label>
                                <input type="checkbox" name="variants[]" value="{{ $variant->variant_id }}" @checked(in_array($variant->variant_id, $chosen))>
                                {{ $variant->name }} · {{ (float) $variant->weight_grams }} g · {{ $variant->sku }}
                                @if (! $variant->is_active || ! $variant->is_on_menu)<small> · Off menu</small>@endif
                            </label>
                            <div class="portal-field">
                                <label for="capacity-{{ $variant->variant_id }}">Items per box</label>
                                <input id="capacity-{{ $variant->variant_id }}" name="capacities[{{ $variant->variant_id }}]" type="number" min="1" max="65535"
                                       value="{{ old('capacities.'.$variant->variant_id, $compatibility->get($variant->variant_id)?->capacity) }}">
                            </div>
                        </div>
                    @endforeach
                </fieldset>
                <div class="portal-form__actions portal-field--wide"><button class="portal-button" type="submit">Save packaging</button></div>
            </form>
        </section>
    </div>
@endsection

@push('portal-assets')
    <script type="module">
        const search = document.querySelector('#packaging-variant-search');
        const variants = [...document.querySelectorAll('.packaging-variant')];
        search.closest('.packaging-search').hidden = false;
        search.addEventListener('input', () => {
            const term = search.value.trim().toLocaleLowerCase();
            for (const variant of variants) {
                variant.hidden = !variant.querySelector('label').textContent.toLocaleLowerCase().includes(term);
            }
            document.querySelector('#packaging-no-match').hidden = variants.some((variant) => !variant.hidden);
        });
    </script>
@endpush
