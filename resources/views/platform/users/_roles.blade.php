{{-- Role checkboxes for one business. Needs $roles (list of {id,name,key}), $checked (ids), optional $businessId. --}}
<fieldset class="roles" @isset($businessId) data-business="{{ $businessId }}" @endisset>
    <legend>Roles</legend>
    @forelse ($roles as $role)
        <label class="check">
            <input type="checkbox" name="roles[]" value="{{ $role['id'] }}" @checked(in_array($role['id'], $checked, true))>
            <span>{{ $role['name'] }}</span>
        </label>
    @empty
        <p class="muted">This business has no roles yet.</p>
    @endforelse
</fieldset>
