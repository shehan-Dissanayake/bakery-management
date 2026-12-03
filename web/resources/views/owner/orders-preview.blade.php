<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bakery Orders Preview</title>
</head>
<body>
    <main>
        <h1>Bakery Orders Preview</h1>

        <table>
            <caption>Sample customer orders</caption>
            <thead>
                <tr>
                    <th scope="col">Reference</th>
                    <th scope="col">Item</th>
                    <th scope="col">Quantity</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td>{{ $order['reference'] }}</td>
                        <td>{{ $order['item'] }}</td>
                        <td>{{ $order['quantity'] }}</td>
                        <td>{{ $order['status'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </main>
</body>
</html>