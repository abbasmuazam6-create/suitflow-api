@extends('platform.layout')

@section('title', $user->name)

@section('content')
    <div class="page-head">
        <h1>{{ $user->name }}</h1>
        <a href="{{ route('platform.users.index', ['business' => $user->business_id]) }}">Back to users</a>
    </div>

    @include('platform.partials.errors')

    <div class="stack">
        <section class="panel">
            <h2>Status</h2>
            <dl class="facts">
                <dt>Business</dt>
                <dd><a href="{{ route('platform.businesses.edit', $user->business_id) }}">{{ $user->business?->name }}</a></dd>
                <dt>Status</dt>
                <dd><x-platform.badge :tone="$user->is_active ? 'ok' : 'warn'">{{ $user->is_active ? 'Active' : 'Disabled' }}</x-platform.badge></dd>
            </dl>
            <div class="form-actions">
                @if ($user->is_active)
                    <form method="post" action="{{ route('platform.users.disable', $user->id) }}">
                        @csrf
                        <button class="btn btn--danger" type="submit">Disable user</button>
                    </form>
                @else
                    <form method="post" action="{{ route('platform.users.enable', $user->id) }}">
                        @csrf
                        <button class="btn" type="submit">Enable user</button>
                    </form>
                @endif
            </div>
        </section>

        <form method="post" action="{{ route('platform.users.update', $user->id) }}" class="panel stack">
            @csrf
            @method('PUT')
            <h2>Account</h2>
            <div class="form form--two">
                <x-platform.field name="name" label="Full name" :value="$user->name" required />
                <x-platform.field name="email" label="Email" type="email" :value="$user->email" autocomplete="off" />
                <x-platform.field name="phone" label="Phone" type="tel" :value="$user->phone" autocomplete="off" hint="Email or phone is required." />
                <x-platform.field name="password" label="New password" type="password" autocomplete="new-password" hint="Leave blank to keep the current password. Changing it signs the user out everywhere." />
            </div>

            @include('platform.users._roles', [
                'roles' => $ownRoles,
                'checked' => array_map('intval', (array) old('roles', $roleIds)),
            ])

            <div class="form-actions">
                <button class="btn" type="submit">Save changes</button>
            </div>
        </form>

        <section class="panel">
            <h2>Move to another business</h2>
            <p class="muted">Their current roles are removed and they are signed out. Pick the roles they get in the new business.</p>

            @include('platform.partials.errors', ['bag' => 'move'])

            @if ($otherBusinesses->isEmpty())
                <p class="muted">There is no other business to move this user to.</p>
            @else
                @php $targetId = (int) old('target_business_id'); @endphp
                <form method="post" action="{{ route('platform.users.move', $user->id) }}" class="stack">
                    @csrf
                    @method('PUT')
                    <div class="field">
                        <label for="target_business_id">New business</label>
                        <select id="target_business_id" name="target_business_id" required>
                            <option value="">Choose a business</option>
                            @foreach ($otherBusinesses as $business)
                                <option value="{{ $business->id }}" @selected($targetId === $business->id)>{{ $business->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div id="move-roles">
                        @foreach ($otherBusinesses as $business)
                            <fieldset class="roles" data-business="{{ $business->id }}">
                                <legend>Roles in {{ $business->name }}</legend>
                                @forelse ($rolesByBusiness[$business->id] ?? [] as $role)
                                    <label class="check">
                                        <input type="checkbox" name="target_roles[]" value="{{ $role['id'] }}"
                                            @checked($targetId === $business->id && in_array($role['id'], array_map('intval', (array) old('target_roles', [])), true))>
                                        <span>{{ $role['name'] }}</span>
                                    </label>
                                @empty
                                    <p class="muted">This business has no roles yet.</p>
                                @endforelse
                            </fieldset>
                        @endforeach
                    </div>

                    <div class="form-actions">
                        <button class="btn btn--quiet" type="submit">Move user</button>
                    </div>
                </form>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        var select = document.getElementById('target_business_id');
        if (!select) { return; }
        var sets = document.querySelectorAll('#move-roles [data-business]');

        function show() {
            sets.forEach(function (set) {
                var match = set.getAttribute('data-business') === select.value;
                set.hidden = !match;
                set.disabled = !match;
            });
        }

        select.addEventListener('change', show);
        show();
    })();
</script>
@endpush
