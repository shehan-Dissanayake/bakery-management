<section class="portal-panel" aria-labelledby="tables-title">
    <h2 id="tables-title">Table availability and active visits</h2>
    @if ($tables->isEmpty())
        <p>No dining tables are set up at this outlet.</p>
    @else
        <div class="walk-in-product-grid">
            @foreach ($tables as $table)
                <article class="walk-in-product-card">
                    <h3>{{ $table->table_label }}</h3>
                    <p>{{ $table->seating_capacity }} seats · <strong>{{ $table->current_booking_id ? 'Occupied' : ($table->is_active ? 'Available' : 'Inactive') }}</strong></p>
                    @if ($table->current_booking_id)
                        <p>{{ $table->current_party_name }} · {{ $table->current_party_size }} guests</p>
                        @if ($table->sale_id)
                            <a href="{{ route('walk-in.sales.show', $table->sale_id) }}">View recorded sale</a>
                        @else
                            <a href="{{ route('walk-in.checkout', ['booking_id' => $table->current_booking_id]) }}">Resume checkout</a>
                        @endif
                        <form method="POST" action="{{ route('dine-in.bookings.complete', $table->current_booking_id) }}">
                            @csrf
                            <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                            <input type="hidden" name="workspace" value="1">
                            <button class="portal-button portal-button--quiet" type="submit">Complete visit</button>
                        </form>
                    @endif
                </article>
            @endforeach
        </div>
    @endif
</section>
