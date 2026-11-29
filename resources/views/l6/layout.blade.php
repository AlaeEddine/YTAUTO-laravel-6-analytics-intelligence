<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title', 'Dashboard') — YTautomation L6</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="l6">
<header class="topbar">
    <div class="brand">
        <span class="badge l6">L6</span>
        <span>YTautomation — Analytics Intelligence</span>
    </div>
    <nav class="nav">
        <a href="{{ route('l6.dashboard') }}" @class(['active' => request()->routeIs('l6.dashboard')])>Vue générale</a>
        <a href="{{ route('l6.videos') }}" @class(['active' => request()->routeIs('l6.videos*')])>Vidéos</a>
        <a href="{{ route('l6.thumbnails') }}" @class(['active' => request()->routeIs('l6.thumbnails')])>Miniatures</a>
        <a href="{{ route('l6.learning') }}" @class(['active' => request()->routeIs('l6.learning*')])>Learning</a>
        <a href="{{ route('l6.connections') }}" @class(['active' => request()->routeIs('l6.connections*')])>Connexions Google</a>
    </nav>
    <form method="POST" action="{{ route('l6.logout') }}">
        @csrf
        <button class="btn small">Déconnexion</button>
    </form>
</header>

<main class="container">
    @if (session('status'))
        <div class="flash ok">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="flash ko">{{ session('error') }}</div>
    @endif

    @yield('content')
</main>

<footer class="foot">
    L6 · base partagée <code>joboffers</code> · tables <code>l6_*</code> ·
    2 projets Google Analytics (FR/AR) séparés des projets d'upload L4 ·
    mesures <span class="tag published">measured</span> vs
    calculs <span class="tag scheduled">calculated</span> vs
    simulations <span class="tag failed">simulation</span>
</footer>
</body>
</html>
