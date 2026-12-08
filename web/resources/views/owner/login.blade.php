@extends('layouts.internal')

@section('title', 'Owner sign-in')
@section('page-eyebrow', 'The Flour Room · Internal portal')
@section('page-title', 'Owner sign-in')
@section('page-description', 'Sign in to manage bakery operations across your outlets.')

@section('content')
    <section class="portal-login-card" aria-label="Business owner sign-in">
        <form class="portal-form" method="POST" action="{{ route('owner.login.store') }}">
            @csrf

            <div class="portal-field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}"
                       autocomplete="username" required autofocus>
                @error('email') <span class="portal-field__error">{{ $message }}</span> @enderror
            </div>

            <div class="portal-field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password"
                       autocomplete="current-password" required>
                @error('password') <span class="portal-field__error">{{ $message }}</span> @enderror
            </div>

            <button class="portal-button" type="submit">Sign in to owner portal</button>
        </form>

        <nav class="portal-login-alternatives" aria-label="Other internal sign-in pages">
            <a href="{{ route('staff.login') }}">Outlet staff sign-in</a>
            <a href="{{ route('supplier.login') }}">Supplier sign-in</a>
        </nav>
    </section>
@endsection
