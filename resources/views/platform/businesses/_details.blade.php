<x-platform.field name="name" label="Business name" :value="$business?->name" required />
<x-platform.field name="phone" label="Phone" type="tel" :value="$business?->phone" />
<x-platform.field name="address" label="Address" :value="$business?->address" />
