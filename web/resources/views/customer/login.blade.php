@extends('layouts.storefront', ['title' => 'Customer sign in'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="account-title">
        <p class="eyebrow"><span class="eyebrow-number">04</span> Welcome back</p>
        <div class="store-intro__row">
            <div>
                <h1 id="account-title">Good to <em>see you.</em></h1>
                <p class="store-intro__copy">Sign in to finish your order or visit your customer profile.</p>
            </div>
            <a class="store-text-link" href="{{ route('catalog.cart') }}">Back to your cart <span aria-hidden="true">↗</span></a>
        </div>
    </section>

    <section class="account-panel reveal">
        <form class="checkout-form" method="POST" action="{{ route('customer.login.store') }}">
            @csrf
            <div class="checkout-field">
                <label for="customer-email">Email</label>
                <input id="customer-email" type="email" name="email" maxlength="254" autocomplete="email"
                       value="{{ old('email') }}" required>
            </div>
            <div class="checkout-field">
                <label for="customer-password">Password</label>
                <input id="customer-password" type="password" name="password" maxlength="72"
                       autocomplete="current-password" required>
            </div>
            <button class="store-button store-button--dark store-button--wide" type="submit">
                Sign in <span aria-hidden="true">↗</span>
            </button>
        </form>
        <p class="account-panel__switch">New to the bakery? <a href="{{ route('customer.register') }}">Create an account</a>.</p>
    </section>
@endsection
