<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Local POS sale import</title>
</head>
<body>
    <main>
        <h1>Local POS sale import</h1>

        @if (session('status'))
            <p role="status">{{ session('status') }}</p>
        @endif

        @if ($errors->any())
            <div role="alert">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($outlets->isEmpty())
            <p>No active outlets are available.</p>
        @else
            <form method="POST" action="{{ route('owner.pos-sales-import.store') }}">
                @csrf

                <label>
                    Outlet
                    <select name="outlet_id" required>
                        @foreach ($outlets as $outlet)
                            <option value="{{ $outlet->outlet_id }}" @selected((string) old('outlet_id') === (string) $outlet->outlet_id)>
                                {{ $outlet->outlet_name }}
                            </option>
                        @endforeach
                    </select>
                </label>

                <label>
                    Website order reference (optional)
                    <input type="text" name="website_order_reference" value="{{ old('website_order_reference') }}" maxlength="64">
                </label>

                <label>
                    POS transaction reference
                    <input type="text" name="pos_transaction_ref" value="{{ old('pos_transaction_ref') }}" maxlength="128" required>
                </label>

                <label>
                    Sale timestamp
                    <input type="datetime-local" name="sold_at" value="{{ old('sold_at', now()->format('Y-m-d\TH:i')) }}" required>
                </label>

                <h2>Sale items</h2>
                <div id="sale-lines">
                    @foreach (old('lines', [0 => ['pos_item_code' => '', 'quantity' => 1, 'actual_unit_price' => '']]) as $index => $line)
                        <fieldset class="sale-line">
                            <legend>Item line</legend>
                            <label>
                                POS item code
                                <input type="text" name="lines[{{ $index }}][pos_item_code]" value="{{ $line['pos_item_code'] ?? '' }}" maxlength="100" required>
                            </label>
                            <label>
                                Quantity
                                <input type="number" name="lines[{{ $index }}][quantity]" value="{{ $line['quantity'] ?? 1 }}" min="1" step="1" required>
                            </label>
                            <label>
                                Actual unit price
                                <input type="number" name="lines[{{ $index }}][actual_unit_price]" value="{{ $line['actual_unit_price'] ?? '' }}" min="0" max="9999999999.99" step="0.01" required>
                            </label>
                            <button type="button" class="remove-sale-line">Remove line</button>
                        </fieldset>
                    @endforeach
                </div>

                <button type="button" id="add-sale-line">Add item line</button>
                <button type="submit">Import POS sale</button>
            </form>

            <template id="sale-line-template">
                <fieldset class="sale-line">
                    <legend>Item line</legend>
                    <label>
                        POS item code
                        <input type="text" name="lines[__INDEX__][pos_item_code]" maxlength="100" required>
                    </label>
                    <label>
                        Quantity
                        <input type="number" name="lines[__INDEX__][quantity]" value="1" min="1" step="1" required>
                    </label>
                    <label>
                        Actual unit price
                        <input type="number" name="lines[__INDEX__][actual_unit_price]" min="0" max="9999999999.99" step="0.01" required>
                    </label>
                    <button type="button" class="remove-sale-line">Remove line</button>
                </fieldset>
            </template>
        @endif

        <p><a href="{{ route('owner.orders') }}">Back to customer orders</a></p>
    </main>

    @if ($outlets->isNotEmpty())
        <script>
            (() => {
                const container = document.getElementById('sale-lines');
                const template = document.getElementById('sale-line-template');
                let nextIndex = container.children.length;

                document.getElementById('add-sale-line').addEventListener('click', () => {
                    const markup = template.innerHTML.replace(/__INDEX__/g, String(nextIndex));
                    container.insertAdjacentHTML('beforeend', markup);
                    nextIndex += 1;
                });

                container.addEventListener('click', (event) => {
                    if (event.target.classList.contains('remove-sale-line') && container.children.length > 1) {
                        event.target.closest('.sale-line').remove();
                    }
                });
            })();
        </script>
    @endif
</body>
</html>
