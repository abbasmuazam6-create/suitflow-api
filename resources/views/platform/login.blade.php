@extends('platform.shell')

@section('title', 'Sign in')

@section('body')
    <div class="auth">
        <div class="auth__brand">
            <p class="label-tag">
                <span class="brand__name">SuitFlow</span>
                <span class="brand__sub">Platform admin</span>
            </p>
            <p class="auth__note">Add businesses, look after their users, and keep every account in order.</p>
        </div>

        <main class="auth__form">
            <form method="post" action="{{ route('platform.login.store') }}" class="form">
                @csrf

                <h1>Sign in</h1>
                <p class="muted">For platform administrators. Business staff sign in through the SuitFlow app.</p>

                @if ($errors->any())
                    <p class="flash flash--error" role="alert">{{ $errors->first() }}</p>
                @endif

                <x-platform.field name="login" label="Email or phone" autocomplete="username" required autofocus />
                <x-platform.field name="password" label="Password" type="password" autocomplete="current-password" required />

                <label class="check">
                    <input type="checkbox" name="remember" value="1">
                    <span>Keep me signed in on this device</span>
                </label>

                <button class="btn" type="submit">Sign in</button>
            </form>
        </main>
    </div>
@endsection
