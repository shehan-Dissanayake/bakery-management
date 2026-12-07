<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Outlet staff sign in</title>
</head>
<body>
    <main>
        <h1>Outlet staff sign in</h1>

        @if ($errors->any())
            <ul role="alert">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        @endif

        <form method="POST" action="{{ route('staff.login.store') }}">
            @csrf

            <p>
                <label for="email">Email</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}"
                       autocomplete="username" maxlength="254" required autofocus>
            </p>

            <p>
                <label for="password">Password</label>
                <input id="password" name="password" type="password"
                       autocomplete="current-password" required>
            </p>

            <button type="submit">Sign in</button>
        </form>

        <p><a href="{{ route('login') }}">Business owner sign in</a></p>
    </main>
</body>
</html>
