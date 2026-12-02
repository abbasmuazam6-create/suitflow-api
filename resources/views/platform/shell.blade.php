<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Admin') - SuitFlow</title>
    <link rel="stylesheet" href="{{ asset('css/platform.css') }}?v={{ filemtime(public_path('css/platform.css')) }}">
</head>
<body>
@yield('body')
@stack('scripts')
</body>
</html>
