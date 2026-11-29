<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Connexion — YTautomation L6</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="login-page">
<div class="login-card">
    <div class="brand big"><span class="badge">L6</span> YTautomation — Social Redirect Manager</div>
    @if (session('status'))<div class="flash ok">{{ session('status') }}</div>@endif
    <form method="POST" action="{{ route('l6.login.submit') }}">
        @csrf
        <label for="email">Adresse e-mail</label>
        <input type="email" id="email" name="email" value="{{ old('email') }}" required autofocus>
        @error('email')<p class="ko">{{ $message }}</p>@enderror

        <label for="password">Mot de passe</label>
        <input type="password" id="password" name="password" required>
        @error('password')<p class="ko">{{ $message }}</p>@enderror

        <label class="check"><input type="checkbox" name="remember" value="1"> Se souvenir de moi</label>

        <button class="btn block">Se connecter</button>
    </form>
    <p class="hint">Compte créé avec la commande <code>php artisan l6:admin:user</code>.</p>
</div>
</body>
</html>
