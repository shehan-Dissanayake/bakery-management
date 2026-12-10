<input type="hidden" name="outlet_id" value="{{ $selectedOutletId }}">
@if ($booking)
    <input type="hidden" name="booking_id" value="{{ $booking->booking_id }}">
@endif
@if ($partySize)
    <input type="hidden" name="party_size" value="{{ $partySize }}">
@endif
