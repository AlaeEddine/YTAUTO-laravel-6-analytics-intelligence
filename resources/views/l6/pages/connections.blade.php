@extends('l6.layout')
@section('title', 'Connexions Google Analytics')

@section('content')
<h1>Connexions Google — deux projets Analytics (séparés des projets d'upload L4)</h1>
<p class="hint">
    URIs de callback à déclarer dans les consoles des DEUX nouveaux projets :
    <code>{{ rtrim(config('app.url'), '/') }}/google/fr/callback</code> et <code>{{ rtrim(config('app.url'), '/') }}/google/ar/callback</code>.
    Ces projets sont distincts des deux projets d'upload L4 : aucun credential/token L4 n'est réutilisé.
</p>

@foreach(['fr', 'ar'] as $code)
    @php($connection = $connections[$code] ?? null)
    <div class="card">
        <h2>Chaîne {{ strtoupper($code) }}</h2>
        <table class="tbl">
            <tr><th>Projet Google</th><td>{{ $connection?->google_project_id ?? config('ytauto.google_projects.'.$code.'.project_id') ?: 'non renseigné (.env)' }}</td></tr>
            <tr><th>Chaîne YouTube</th><td>{{ $connection?->youtube_channel_id ?? 'lue de l4_channels à l\'autorisation' }}</td></tr>
            <tr><th>Statut</th><td><span class="tag {{ $connection?->status ?? 'pending' }}">{{ $connection?->status ?? 'jamais autorisée' }}</span></td></tr>
            <tr><th>Token expire</th><td>{{ $connection?->token_expires_at?->format('d/m/Y H:i') ?? '—' }}</td></tr>
            <tr><th>Dernière sync</th><td>{{ $connection?->last_sync_at?->format('d/m H:i') ?? '—' }}</td></tr>
            <tr><th>Quota du jour</th><td>
                @php($dayRows = $quotaRows->where('channel_code', $code))
                {{ $dayRows->isEmpty() ? '0 unité' : $dayRows->map(fn($q) => "{$q->api}: {$q->units_used} unités ({$q->usage_date?->format('d/m')})")->implode(' · ') }}
            </td></tr>
        </table>
        @if($connection?->last_error)
            <p class="flash ko">{{ $connection->last_error }}</p>
        @endif
        <div class="actions">
            @if(! $connection || ! $connection->isConnected())
                <a class="btn" href="{{ route('l6.connections.authorize', $code) }}">Autoriser la chaîne {{ strtoupper($code) }}</a>
            @else
                <a class="btn small" href="{{ route('l6.connections.authorize', $code) }}">Réautoriser</a>
                <form method="POST" action="{{ route('l6.connections.disconnect', $code) }}"
                      onsubmit="return confirm('Révoquer la connexion {{ strtoupper($code) }} ? L\'historique est conservé.')">
                    @csrf <button class="btn small danger">Révoquer</button>
                </form>
            @endif
        </div>
    </div>
@endforeach

<div class="card">
    <h2>Journal des API Google (secrets expurgés)</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Périmètre</th><th>Événement</th><th>HTTP</th><th>Quand</th></tr></thead>
        <tbody>
        @forelse($apiEvents as $event)
            <tr>
                <td>{{ $event->id }}</td>
                <td>{{ $event->scope }}</td>
                <td>{{ $event->event }}</td>
                <td>{{ $event->http_status ?? '—' }}</td>
                <td>{{ $event->created_at?->format('d/m H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="5" class="hint">Aucun événement API.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
