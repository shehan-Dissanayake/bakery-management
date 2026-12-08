@extends('layouts.storefront', ['title' => 'My account'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="account-title">
        <p class="eyebrow"><span class="eyebrow-number">04</span> Your bakery account</p>
        <div class="store-intro__row">
            <div>
                <h1 id="account-title">Your <em>profile.</em></h1>
                <p class="store-intro__copy">Update the details saved to your customer profile.</p>
            </div>
            <a class="store-text-link" href="{{ route('catalog.index') }}">Continue shopping <span aria-hidden="true">↗</span></a>
        </div>
    </section>

    <section class="account-panel reveal">
        <form class="checkout-form" method="POST" action="{{ route('customer.profile.update') }}">
            @csrf
            @method('PUT')
            <div class="checkout-field">
                <label for="customer-name">Name</label>
                <input id="customer-name" type="text" name="name" maxlength="150" autocomplete="name"
                       value="{{ old('name', $profile->name) }}" required>
            </div>
            <div class="checkout-field">
                <label for="customer-phone">Sri Lankan mobile number</label>
                <input id="customer-phone" type="tel" name="phone" maxlength="32" autocomplete="tel"
                       inputmode="tel" value="{{ old('phone', $profile->phone) }}" required>
            </div>
            <button class="store-button store-button--dark store-button--wide" type="submit">
                Save profile <span aria-hidden="true">↗</span>
            </button>
        </form>
        <div class="account-panel__links">
            <a class="store-button store-button--outline" href="{{ route('customer.orders') }}">View my orders <span aria-hidden="true">↗</span></a>
            <form method="POST" action="{{ route('customer.logout') }}">
                @csrf
                <button class="store-button store-button--outline" type="submit">Sign out</button>
            </form>
        </div>
    </section>
@endsection
