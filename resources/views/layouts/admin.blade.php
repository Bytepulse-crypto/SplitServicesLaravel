<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Admin') — Split Services</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700&family=Syne:wght@600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/site.css') }}?v=20261210b">
</head>
<body class="admin-body">
    <div class="noise" aria-hidden="true"></div>
    <div class="orb orb-a" aria-hidden="true"></div>
    <div class="orb orb-b" aria-hidden="true"></div>

    <header class="admin-top">
        <a class="brand" href="{{ auth()->check() ? route('admin.dashboard') : route('home') }}">
            <img src="{{ asset('images/logo-full.png') }}" alt="Split Services" class="brand-logo">
        </a>
        <div class="admin-top-actions">
            <a href="{{ route('home') }}" class="btn btn-ghost btn-sm">View site</a>
            @auth
                <form method="post" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-ghost btn-sm">Log out</button>
                </form>
            @endauth
        </div>
    </header>

    <main class="admin-main">
        @yield('content')
    </main>
</body>
</html>
