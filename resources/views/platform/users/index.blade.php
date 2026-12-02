@extends('platform.layout')

@section('title', 'Users')

@section('content')
    <div class="page-head">
        <h1>Users</h1>
        <a class="btn" href="{{ route('platform.users.create', array_filter(['business' => request('business')])) }}">Add user</a>
    </div>

    @include('platform.partials.errors')

    <form method="get" class="filters" role="search">
        <div class="field">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Name, email or phone">
        </div>
        <div class="field">
            <label for="business">Business</label>
            <select id="business" name="business">
                <option value="">All businesses</option>
                @foreach ($businesses as $business)
                    <option value="{{ $business->id }}" @selected((string) request('business') === (string) $business->id)>{{ $business->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="disabled" @selected(request('status') === 'disabled')>Disabled</option>
            </select>
        </div>
        <button class="btn btn--quiet" type="submit">Filter</button>
    </form>

    @if ($users->isEmpty())
        <div class="empty">
            <p>No users match. Change the filters or add a user to a business.</p>
            <a class="btn" href="{{ route('platform.users.create') }}">Add user</a>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>User</th><th>Business</th><th>Roles</th><th>Status</th></tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td>
                                <a href="{{ route('platform.users.edit', $user->id) }}">{{ $user->name }}</a>
                                <span class="cell-sub">{{ $user->email ?: $user->phone }}</span>
                            </td>
                            <td>{{ $user->business?->name }}</td>
                            <td>{{ implode(', ', $roleNames[$user->id] ?? []) ?: '-' }}</td>
                            <td><x-platform.badge :tone="$user->is_active ? 'ok' : 'warn'">{{ $user->is_active ? 'Active' : 'Disabled' }}</x-platform.badge></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $users->links('pagination::bootstrap-4') }}
    @endif
@endsection
