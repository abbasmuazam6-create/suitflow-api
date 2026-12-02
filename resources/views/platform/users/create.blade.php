@extends('platform.layout')

@section('title', 'Add user')

@section('content')
    @php
        $selected = (int) old('business_id', request('business'));
        $checked = array_map('intval', (array) old('roles', []));
    @endphp

    <div class="page-head">
        <h1>Add user</h1>
        <a href="{{ route('platform.users.index') }}">Back to users</a>
    </div>

    @include('platform.partials.errors')

    <form method="post" action="{{ route('platform.users.store') }}" class="stack">
        @csrf

        <section class="panel">
            <h2>Account</h2>
            <div class="form form--two">
                <div class="field">
                    <label for="business_id">Business</label>
                    <select id="business_id" name="business_id" required>
                        <option value="">Choose a business</option>
                        @foreach ($businesses as $business)
                            <option value="{{ $business->id }}" @selected($selected === $business->id)>{{ $business->name }}</option>
                        @endforeach
                    </select>
                </div>
                <x-platform.field name="name" label="Full name" required />
                <x-platform.field name="email" label="Email" type="email" autocomplete="off" />
                <x-platform.field name="phone" label="Phone" type="tel" autocomplete="off" hint="Email or phone is required." />
                <x-platform.field name="password" label="Password" type="password" autocomplete="new-password" hint="At least 8 characters." required />
            </div>
        </section>

        <section class="panel" id="role-sets">
            @foreach ($businesses as $business)
                @include('platform.users._roles', [
                    'roles' => $rolesByBusiness[$business->id] ?? [],
                    'checked' => $selected === $business->id ? $checked : [],
                    'businessId' => $business->id,
                ])
            @endforeach
            <p class="muted" id="roles-empty">Choose a business to see its roles.</p>
        </section>

        <div class="form-actions">
            <button class="btn" type="submit">Add user</button>
            <a class="btn btn--quiet" href="{{ route('platform.users.index') }}">Cancel</a>
        </div>
    </form>
@endsection

@push('scripts')
<script>
    (function () {
        var select = document.getElementById('business_id');
        var sets = document.querySelectorAll('#role-sets [data-business]');
        var empty = document.getElementById('roles-empty');

        function show() {
            var chosen = select.value;
            sets.forEach(function (set) {
                var match = set.getAttribute('data-business') === chosen;
                set.hidden = !match;
                // Hidden roles must not be submitted.
                set.disabled = !match;
            });
            empty.hidden = chosen !== '';
        }

        select.addEventListener('change', show);
        show();
    })();
</script>
@endpush
