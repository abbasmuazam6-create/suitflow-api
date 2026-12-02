<x-platform.field name="name" label="Business name" :value="$business?->name" required />
<x-platform.field name="phone" label="Phone" type="tel" :value="$business?->phone" />
<x-platform.field name="address" label="Address" :value="$business?->address" />

<input type="hidden" name="manufacturing_enabled" value="0">
<label class="check">
    <input type="checkbox" name="manufacturing_enabled" value="1"
        @checked(old('manufacturing_enabled', $business?->manufacturingEnabled() ?? true))>
    <span>This business manufactures suits</span>
</label>
