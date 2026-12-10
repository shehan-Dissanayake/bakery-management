<section class="portal-panel" aria-labelledby="recent-title">
    <h2 id="recent-title">Recent walk-in sales</h2>
    @if ($sales->isEmpty())
        <p>No walk-in sales recorded at this outlet.</p>
    @else
        <div class="portal-table-wrap">
            <table class="portal-table">
                <thead><tr><th scope="col">Sale</th><th scope="col">Customer</th><th scope="col">Type</th><th scope="col">Recorded</th></tr></thead>
                <tbody>
                    @foreach ($sales as $sale)
                        <tr>
                            <th scope="row"><a href="{{ route('walk-in.sales.show', $sale->sale_id) }}">SALE-{{ str_pad($sale->sale_id, 5, '0', STR_PAD_LEFT) }}</a></th>
                            <td>{{ $sale->name }}</td>
                            <td>{{ $sale->dine_in_booking_id ? 'Dine-in' : 'Takeaway' }}</td>
                            <td>{{ \Illuminate\Support\Carbon::parse($sale->sold_at)->format('M j, Y · g:i a') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>
