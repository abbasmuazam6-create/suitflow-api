@extends('platform.layout')

@section('title', 'Businesses')

@section('content')
    <div class="page-head">
        <h1>Businesses</h1>
        <a class="btn" href="{{ route('platform.businesses.create') }}">Add business</a>
    </div>

    @include('platform.partials.errors')

    <form method="get" class="filters" role="search">
        <div class="field">
            <label for="q">Search</label>
            <input id="q" name="q" type="search" value="{{ request('q') }}" placeholder="Name or slug">
        </div>
        <div class="field">
            <label for="status">Status</label>
            <select id="status" name="status">
                <option value="">All</option>
                <option value="active" @selected(request('status') === 'active')>Active</option>
                <option value="suspended" @selected(request('status') === 'suspended')>Suspended</option>
            </select>
        </div>
        <button class="btn btn--quiet" type="submit">Filter</button>
    </form>

    @if ($businesses->isEmpty())
        <div class="empty">
            <p>No businesses match. Change the filters or add a new business.</p>
            <a class="btn" href="{{ route('platform.businesses.create') }}">Add business</a>
        </div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr><th>Business</th><th>Status</th><th>Phone</th><th class="num">Users</th></tr>
                </thead>
                <tbody>
                    @foreach ($businesses as $business)
                        <tr>
                            <td>
                                <a href="{{ route('platform.businesses.edit', $business) }}">{{ $business->name }}</a>
                                <span class="cell-sub">{{ $business->slug }}</span>
                            </td>
                            <td><x-platform.badge :tone="$business->isActive() ? 'ok' : 'warn'">{{ $business->isActive() ? 'Active' : 'Suspended' }}</x-platform.badge></td>
                            <td>{{ $business->phone ?: '-' }}</td>
                            <td class="num">
                                <a href="{{ route('platform.users.index', ['business' => $business->id]) }}">{{ $business->users_count ?? '' }}</a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $businesses->links('pagination::bootstrap-4') }}
    @endif
@endsection
