@foreach (\App\Support\Features::grouped() as $group => $items)
    <fieldset class="roles options">
        <legend>{{ $group }}</legend>
        @foreach ($items as $key => $item)
            <input type="hidden" name="features[{{ $key }}]" value="0">
            <label class="check check--top">
                <input type="checkbox" name="features[{{ $key }}]" value="1"
                    @checked(old('features.'.$key, $business?->featureEnabled($key) ?? true))>
                <span>
                    {{ $item['label'] }}
                    <span class="cell-sub">{{ $item['description'] }}</span>
                </span>
            </label>
        @endforeach
    </fieldset>
@endforeach
