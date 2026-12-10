<div class="portal-field">
    <label for="outlet-name">Outlet name</label>
    <input id="outlet-name" name="outlet_name" value="{{ old('outlet_name', $outlet?->outlet_name) }}" maxlength="150" required>
</div>
<div class="portal-field">
    <label for="outlet-address">Address</label>
    <textarea id="outlet-address" name="address" rows="2" maxlength="255" required>{{ old('address', $outlet?->address) }}</textarea>
</div>
