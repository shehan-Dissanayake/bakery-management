@extends('layouts.internal')

@section('title', 'Supplier sign-in')
@section('page-title', 'Supplier sign-in')
@section('page-description', 'Sign in to submit and manage your offers.')

@section('content')
    <section class="portal-login-card" aria-label="Supplier sign-in">
        <form class="portal-form" method="POST" action="{{ route('supplier.login.store') }}">
            @csrf

            <div class="portal-field">
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}"
                       autocomplete="username" required>
                @error('email') <span class="portal-field__error">{{ $message }}</span> @enderror
            </div>

            <div class="portal-field">
                <label for="password">Password</label>
                <input id="password" name="password" type="password"
                       autocomplete="current-password" required>
                @error('password') <span class="portal-field__error">{{ $message }}</span> @enderror
            </div>

            <button class="portal-button" type="submit">Sign in</button>
        </form>
    </section>
@endsection
