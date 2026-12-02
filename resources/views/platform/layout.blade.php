@extends('platform.shell')

@section('body')
    <a class="skip" href="#main">Skip to content</a>

    <div class="shell">
        <aside class="sidebar">
            <a class="brand" href="{{ route('platform.dashboard') }}">
                <span class="brand__name">SuitFlow</span>
                <span class="brand__sub">Platform admin</span>
            </a>

            <nav class="nav" aria-label="Main">
                @php
                    $items = [
                        ['platform.dashboard', 'Overview', 'platform.dashboard'],
                        ['platform.businesses.index', 'Businesses', 'platform.businesses.*'],
                        ['platform.users.index', 'Users', 'platform.users.*'],
                    ];
                @endphp
                @foreach ($items as [$route, $label, $pattern])
                    @php $active = request()->routeIs($pattern); @endphp
                    <a href="{{ route($route) }}" class="nav__link{{ $active ? ' is-active' : '' }}" @if ($active) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>

            <div class="sidebar__foot">
                <p class="who">{{ auth()->user()->name }}</p>
                <form method="post" action="{{ route('platform.logout') }}">
                    @csrf
                    <button class="link-button" type="submit">Sign out</button>
                </form>
            </div>
        </aside>

        <main id="main" class="main">
            @if (session('status'))
                <p class="flash" role="status">{{ session('status') }}</p>
            @endif

            @yield('content')
        </main>
    </div>
@endsection
