<section class="portal-panel" aria-labelledby="waiting-title">
    <h2 id="waiting-title">Waiting list</h2>
    @if ($waiting->isEmpty())
        <p>No customers are waiting.</p>
    @else
        <div class="portal-stack">
            @foreach ($waiting as $visit)
                @php($suitable = $availableTables->where('seating_capacity', '>=', $visit->party_size))
                <article class="walk-in-waiting-row">
                    <div><strong>{{ $visit->party_name }}</strong><br>{{ $visit->party_size }} guests</div>
                    @if ($suitable->isNotEmpty())
                        <form class="portal-form__actions" method="POST" action="{{ route('dine-in.bookings.seat', $visit->booking_id) }}">
                            @csrf
                            <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                            <input type="hidden" name="workspace" value="1">
                            <div class="portal-field">
                                <label for="waiting-table-{{ $visit->booking_id }}">Available table</label>
                                <select id="waiting-table-{{ $visit->booking_id }}" name="dining_table_id" required>
                                    @foreach ($suitable as $table)
                                        <option value="{{ $table->dining_table_id }}">{{ $table->table_label }} · {{ $table->seating_capacity }} seats</option>
                                    @endforeach
                                </select>
                            </div>
                            <button class="portal-button" type="submit">Seat customer</button>
                        </form>
                    @else
                        <p>No suitable table available</p>
                    @endif
                    <form method="POST" action="{{ route('dine-in.bookings.cancel', $visit->booking_id) }}">
                        @csrf
                        <input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
                        <input type="hidden" name="workspace" value="1">
                        <button class="portal-button portal-button--quiet" type="submit">Remove from list</button>
                    </form>
                </article>
            @endforeach
        </div>
    @endif
</section>
