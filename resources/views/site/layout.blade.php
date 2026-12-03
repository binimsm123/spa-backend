<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="@yield('description')">
    <title>@yield('title') | Charuway</title>
    <link rel="icon" type="image/png" sizes="64x64" href="{{ asset('site/charuway-favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('site/charuway.css') }}">
</head>
<body>
    <a class="skip-link" href="#main">Skip to content</a>
    <header class="site-header">
        <div class="container site-nav">
            <a class="brand" href="{{ route('site.home', [], false) }}">
                <img src="{{ asset('site/charuway-mark.png') }}" alt="" width="36" height="36">
                Charuway
            </a>
            <nav aria-label="Main navigation">
                <a href="{{ route('site.home', [], false) }}#how-it-works">How it works</a>
                <a href="{{ route('site.privacy', [], false) }}" @if (request()->routeIs('site.privacy')) aria-current="page" @endif>Privacy</a>
            </nav>
        </div>
    </header>
    <main id="main">
        @yield('content')
    </main>
    <footer class="site-footer">
        <div class="container site-nav">
            <a class="brand" href="{{ route('site.home', [], false) }}">
                <img src="{{ asset('site/charuway-mark.png') }}" alt="" width="36" height="36">
                Charuway
            </a>
            <a href="{{ route('site.privacy', [], false) }}">Privacy Policy</a>
        </div>
    </footer>
</body>
</html>
