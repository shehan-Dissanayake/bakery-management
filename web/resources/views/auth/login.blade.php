@extends('layouts.storefront', ['title' => 'Sign in'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="account-title">
        <p class="eyebrow"><span class="eyebrow-number">04</span> Welcome back</p>
        <div class="store-intro__row">
            <div>
                <h1 id="account-title">Good to <em>see you.</em></h1>
                <p class="store-intro__copy">Customers, owners, outlet staff, and suppliers can sign in here with their account email and password.</p>
            </div>
            <a class="store-text-link" href="{{ route('catalog.cart') }}">Back to your cart <span aria-hidden="true">↗</span></a>
        </div>
    </section>

    <section class="account-panel reveal">
        <form class="checkout-form" method="POST" action="{{ route('login.store') }}">
            @csrf
            <div class="checkout-field">
                <label for="login-email">Email</label>
                <input id="login-email" type="email" name="email" maxlength="254" autocomplete="email"
                       value="{{ old('email') }}" required>
            </div>
            <div class="checkout-field">
                <label for="login-password">Password</label>
                <input id="login-password" type="password" name="password" maxlength="72"
                       autocomplete="current-password" required>
            </div>
            <button class="store-button store-button--dark store-button--wide" type="submit">
                Sign in <span aria-hidden="true">↗</span>
            </button>
        </form>

        <p class="account-panel__switch">
            New here? <a href="{{ route('customer.register') }}">Create a customer account</a>
        </p>
    </section>
@endsection
