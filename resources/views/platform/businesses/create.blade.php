@extends('platform.layout')

@section('title', 'Add business')

@section('content')
    <div class="page-head">
        <h1>Add business</h1>
        <a href="{{ route('platform.businesses.index') }}">Back to businesses</a>
    </div>

    @include('platform.partials.errors')

    <form method="post" action="{{ route('platform.businesses.store') }}" class="stack">
        @csrf

        <section class="panel">
            <h2>Business</h2>
            <p class="muted">Its standard roles are created automatically.</p>
            <div class="form form--two">
                @include('platform.businesses._details', ['business' => null])
            </div>
        </section>

        <section class="panel">
            <h2>Options</h2>
            <p class="muted">Everything is on to start. Turn off what this business should not use. You can change this later.</p>
            @include('platform.businesses._features', ['business' => null])
        </section>

        <section class="panel">
            <h2>First admin</h2>
            <p class="muted">This person signs in with email or phone and can add the rest of the staff.</p>
            <div class="form form--two">
                <x-platform.field name="admin[name]" label="Full name" required />
                <x-platform.field name="admin[email]" label="Email" type="email" autocomplete="off" />
                <x-platform.field name="admin[phone]" label="Phone" type="tel" autocomplete="off" hint="Email or phone is required." />
                <x-platform.field name="admin[password]" label="Password" type="password" autocomplete="new-password" hint="At least 8 characters." required />
            </div>
        </section>

        <div class="form-actions">
            <button class="btn" type="submit">Add business</button>
            <a class="btn btn--quiet" href="{{ route('platform.businesses.index') }}">Cancel</a>
        </div>
    </form>
@endsection
