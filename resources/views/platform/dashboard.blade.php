@extends('platform.layout')

@section('title', 'Overview')

@section('content')
    <div class="page-head">
        <h1>Overview</h1>
        <a class="btn" href="{{ route('platform.businesses.create') }}">Add business</a>
    </div>

    <dl class="figures">
        <div class="figure">
            <dt>Active businesses</dt>
            <dd>{{ $figures['businesses_active'] }}</dd>
        </div>
        <div class="figure">
            <dt>Suspended businesses</dt>
            <dd>{{ $figures['businesses_suspended'] }}</dd>
        </div>
        <div class="figure">
            <dt>Active users</dt>
            <dd>{{ $figures['users_active'] }}</dd>
        </div>
        <div class="figure">
            <dt>Disabled users</dt>
            <dd>{{ $figures['users_disabled'] }}</dd>
        </div>
    </dl>

    <div class="split">
        <section aria-labelledby="attention-title">
            <h2 id="attention-title">Needs attention</h2>
            @if ($withoutAdmin->isEmpty() && $figures['users_disabled'] === 0)
                <p class="muted">Nothing needs your attention.</p>
            @else
                <ul class="attention">
                    @foreach ($withoutAdmin as $business)
                        <li>
                            <a href="{{ route('platform.businesses.edit', $business) }}">{{ $business->name }}</a>
                            <span class="cell-sub">No active admin. Add one or enable an existing admin.</span>
                        </li>
                    @endforeach
                    @if ($figures['users_disabled'] > 0)
                        <li>
                            <a href="{{ route('platform.users.index', ['status' => 'disabled']) }}">{{ $figures['users_disabled'] }} disabled {{ \Illuminate\Support\Str::plural('user', $figures['users_disabled']) }}</a>
                        </li>
                    @endif
                </ul>
            @endif
        </section>

        <section aria-labelledby="newest-title">
            <h2 id="newest-title">Newest businesses</h2>
            @if ($newest->isEmpty())
                <div class="empty">
                    <p>No businesses yet. Add the first one to give its admin access.</p>
                    <a class="btn" href="{{ route('platform.businesses.create') }}">Add business</a>
                </div>
            @else
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr><th>Business</th><th>Status</th><th class="num">Users</th></tr>
                        </thead>
                        <tbody>
                            @foreach ($newest as $business)
                                <tr>
                                    <td><a href="{{ route('platform.businesses.edit', $business) }}">{{ $business->name }}</a></td>
                                    <td><x-platform.badge :tone="$business->isActive() ? 'ok' : 'warn'">{{ $business->isActive() ? 'Active' : 'Suspended' }}</x-platform.badge></td>
                                    <td class="num">{{ $business->users_count }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>
    </div>
@endsection
