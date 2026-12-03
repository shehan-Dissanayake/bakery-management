<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Bakery catalog</title>
</head>
<body>
    <main>
        <h1>Bakery catalog</h1>

        @if ($items->isEmpty())
            <p>No products are available to browse yet.</p>
        @else
            <ul>
                @foreach ($items as $item)
                    <li>
                        {{ $item->name }}
                        —
                        {{ rtrim(rtrim($item->weight_grams, '0'), '.') }} g
                        —
                        Rs. {{ $item->unit_price }}
                    </li>
                @endforeach
            </ul>

            {{ $items->links() }}
        @endif
    </main>
</body>
</html>