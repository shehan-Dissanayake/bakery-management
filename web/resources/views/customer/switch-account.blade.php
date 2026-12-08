@extends('layouts.storefront', ['title' => 'Switch account'])

@section('content')
    <section class="store-intro reveal" aria-labelledby="switch-account-title">
        <p class="eyebrow"><span class="eyebrow-number">04</span> Active session</p>
        <div class="store-intro__row">
            <div>
                <h1 id="switch-account-title">You're signed in as <em>{{ $roleLabel }}.</em></h1>
                <p class="store-intro__copy">
                    You are currently signed in as {{ $accountName }}. Return to your portal or sign out to continue to customer login.
                </p>
            </div>
            <a class="store-text-link" href="{{ route('catalog.cart') }}">Back to your cart <span aria-hidden="true">↗</span></a>
        </div>
    </section>

    <section class="account-panel reveal">
        <div class="checkout-form">
            <a class="store-button store-button--dark store-button--wide" href="{{ $portalUrl }}">
                Return to your portal <span aria-hidden="true">↗</span>
            </a>

            <form method="POST" action="{{ $logoutUrl }}">
                @csrf
                <input type="hidden" name="redirect_to" value="customer.login">
                <button class="store-button store-button--wide" type="submit">
                    Sign out and continue to customer login
                </button>
            </form>
        </div>
    </section>
@endsection
