@extends('layouts.storefront', ['title' => 'Create account'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="account-title">
        <p class="eyebrow"><span class="eyebrow-number">04</span> Your bakery account</p>
        <div class="store-intro__row">
            <div>
                <h1 id="account-title">Make it <em>yours.</em></h1>
                <p class="store-intro__copy">Create an account to place orders and keep your details close at hand.</p>
            </div>
            <a class="store-text-link" href="{{ route('catalog.cart') }}">Back to your cart <span aria-hidden="true">↗</span></a>
        </div>
    </section>

    <section class="account-panel reveal">
        <form class="checkout-form" method="POST" action="{{ route('customer.register.store') }}">
            @csrf
            <div class="checkout-field">
                <label for="customer-name">Name</label>
                <input id="customer-name" type="text" name="name" maxlength="150" autocomplete="name"
                       value="{{ old('name') }}" required>
            </div>
            <div class="checkout-field">
                <label for="customer-phone">Sri Lankan mobile number</label>
                <input id="customer-phone" type="tel" name="phone" maxlength="32" autocomplete="tel"
                       inputmode="tel" placeholder="07XXXXXXXX or +947XXXXXXXX"
                       value="{{ old('phone') }}" required>
                <span class="checkout-field__hint">This number is saved on your profile and future orders.</span>
            </div>
            <div class="checkout-field">
                <label for="customer-email">Email</label>
                <input id="customer-email" type="email" name="email" maxlength="254" autocomplete="email"
                       value="{{ old('email') }}" required>
            </div>
            <div class="checkout-field">
                <label for="customer-password">Password</label>
                <input id="customer-password" type="password" name="password" minlength="12" maxlength="72"
                       autocomplete="new-password" required>
                <span class="checkout-field__hint">Use at least 12 characters.</span>
            </div>
            <div class="checkout-field">
                <label for="customer-password-confirmation">Confirm password</label>
                <input id="customer-password-confirmation" type="password" name="password_confirmation"
                       minlength="12" maxlength="72" autocomplete="new-password" required>
            </div>
            <button class="store-button store-button--dark store-button--wide" type="submit">
                Create account <span aria-hidden="true">↗</span>
            </button>
        </form>
        <p class="account-panel__switch">Already have an account? <a href="{{ route('customer.login') }}">Sign in</a>.</p>
    </section>
@endsection
