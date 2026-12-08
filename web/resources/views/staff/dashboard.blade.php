<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $outlet->outlet_name }} staff dashboard</title>
</head>
<body>
    <main>
        <h1>{{ $outlet->outlet_name }} staff dashboard</h1>
        <p>This account can manage dine-in visits and view inventory for this outlet.</p>
        <nav aria-label="Outlet staff actions">
            <ul>
                <li><a href="{{ route('dine-in.bookings') }}">Dine-in bookings and walk-in customers</a></li>
                <li><a href="{{ route('staff.inventory') }}">View outlet inventory</a></li>
            </ul>
        </nav>
        <form method="POST" action="{{ route('staff.logout') }}">
            @csrf
            <button type="submit">Sign out</button>
        </form>
    </main>
</body>
</html>
