@extends('layouts.internal')

@section('title', 'Supplier offers')
@section('page-eyebrow', 'Supplier workspace')
@section('page-title', 'Supplier offers')
@section('page-description', 'Submit or update the unit cost you quote to the bakery.')

@section('content')
    <div class="portal-stack">
        <section class="portal-outlet-banner" aria-label="Supplier account">
            <div>
                <span class="portal-outlet-banner__label">Supplier business</span>
                <strong>{{ $supplier->name }}</strong>
            </div>
            @if ($supplier->contact_phone)
                <p class="portal-outlet-banner__note">{{ $supplier->contact_phone }}</p>
            @endif
        </section>

        <section class="portal-panel">
            <h2>Catalog offers</h2>
            @if ($variants->isEmpty())
                <p>No active catalog variants are available.</p>
            @else
                <p>{{ $variants->where('own_offer_is_active', true)->count() }} active offers · {{ $variants->whereNull('own_offer_id')->count() }} variants without an offer</p>
                <div class="portal-table-wrap">
                    <table class="portal-table">
                        <thead>
                            <tr>
                                <th scope="col">Product</th>
                                <th scope="col">Your offer</th>
                                <th scope="col">Status</th>
                                <th scope="col">Submit or update</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($variants as $variant)
                                <tr>
                                    <th scope="row">{{ $variant->product_name }} · {{ $variant->formatted_weight }} g</th>
                                    <td>
                                        {{ $variant->formatted_unit_cost === null ? 'No offer' : 'Rs. '.$variant->formatted_unit_cost }}
                                        @if ($variant->own_offer_updated_at)
                                            <br><small>Updated {{ substr($variant->own_offer_updated_at, 0, 10) }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        <span @class(['portal-status', 'portal-status--active' => $variant->own_offer_is_active])>
                                            {{ $variant->own_offer_id === null ? 'Not submitted' : ($variant->own_offer_is_active ? 'Active' : 'Inactive') }}
                                        </span>
                                    </td>
                                    <td>
                                        <form method="POST" action="{{ route('supplier.offers.store') }}">
                                            @csrf
                                            <input type="hidden" name="variant_id" value="{{ $variant->variant_id }}">
                                            <div class="portal-field">
                                                <label for="offer-{{ $variant->variant_id }}">Unit cost (Rs.)</label>
                                                <input id="offer-{{ $variant->variant_id }}" type="number" name="unit_cost"
                                                       value="{{ (string) old('variant_id') === (string) $variant->variant_id ? old('unit_cost') : $variant->formatted_unit_cost }}"
                                                       min="0.01" max="9999999999.99" step="0.01" required>
                                            </div>
                                            <button class="portal-button" type="submit">
                                                {{ $variant->own_offer_id === null ? 'Submit offer' : 'Update offer' }}
                                            </button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
