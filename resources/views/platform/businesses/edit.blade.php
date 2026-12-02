@extends('platform.layout')

@section('title', $business->name)

@section('content')
    <div class="page-head">
        <h1>{{ $business->name }}</h1>
        <a href="{{ route('platform.businesses.index') }}">Back to businesses</a>
    </div>

    @include('platform.partials.errors')

    <div class="stack">
        <section class="panel">
            <h2>Status</h2>
            <dl class="facts">
                <dt>Status</dt>
                <dd><x-platform.badge :tone="$business->isActive() ? 'ok' : 'warn'">{{ $business->isActive() ? 'Active' : 'Suspended' }}</x-platform.badge></dd>
                <dt>Slug</dt>
                <dd>{{ $business->slug }}</dd>
                <dt>Users</dt>
                <dd><a href="{{ route('platform.users.index', ['business' => $business->id]) }}">{{ $business->users_count }}</a></dd>
            </dl>
            <div class="form-actions">
                @if ($business->isActive())
                    <form method="post" action="{{ route('platform.businesses.suspend', $business) }}">
                        @csrf
                        <button class="btn btn--danger" type="submit">Suspend business</button>
                    </form>
                @else
                    <form method="post" action="{{ route('platform.businesses.activate', $business) }}">
                        @csrf
                        <button class="btn" type="submit">Activate business</button>
                    </form>
                @endif
                <a class="btn btn--quiet" href="{{ route('platform.users.create', ['business' => $business->id]) }}">Add user</a>
            </div>
        </section>

        <form method="post" action="{{ route('platform.businesses.update', $business) }}" class="panel">
            @csrf
            @method('PUT')
            <h2>Details</h2>
            <div class="form form--two">
                @include('platform.businesses._details', ['business' => $business])
            </div>

            <h2 class="options-title">Options</h2>
            <p class="muted">Turned-off options disappear from the app and the API refuses them for this business. Data already recorded is kept.</p>
            @include('platform.businesses._features', ['business' => $business])

            <div class="form-actions">
                <button class="btn" type="submit">Save changes</button>
            </div>
        </form>
    </div>
@endsection
