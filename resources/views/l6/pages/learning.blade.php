@extends('l6.layout')
@section('title', 'Learning Center')

@section('content')
<h1>Learning Center — observations, recommandations, expériences</h1>

<div class="card">
    <h2>Observations (déterministes, échantillons affichés)</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Type</th><th>Langue</th><th>Sujet</th><th>Description</th><th>n</th><th>Confiance</th><th>Quand</th></tr></thead>
        <tbody>
        @forelse($observations as $observation)
            <tr>
                <td>{{ $observation->id }}</td>
                <td><span class="tag {{ $observation->kind === 'anomaly' ? 'failed' : 'scheduled' }}">{{ $observation->kind }}</span></td>
                <td>{{ strtoupper($observation->language ?? '-') }}</td>
                <td><code>{{ $observation->topic }}</code></td>
                <td>{{ \Illuminate\Support\Str::limit($observation->description, 96) }}</td>
                <td>{{ $observation->sample_size }}</td>
                <td>{{ $observation->confidence }}</td>
                <td>{{ $observation->observed_at?->format('d/m H:i') }}</td>
            </tr>
        @empty
            <tr><td colspan="8" class="hint">Aucune observation : lancez <code>l6:learning:run</code>.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Recommandations versionnées</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Stratégie</th><th>Langue</th><th>Confiance</th><th>n</th><th>Statut</th><th>Actions</th></tr></thead>
        <tbody>
        @forelse($recommendations as $r)
            <tr>
                <td>{{ $r->id }}</td>
                <td><code>{{ $r->strategy_key }}</code> v{{ $r->version }}</td>
                <td>{{ strtoupper($r->language ?? '-') }}</td>
                <td>{{ $r->confidence }}</td>
                <td>{{ $r->sample_size }}</td>
                <td><span class="tag {{ $r->status }}">{{ $r->status }}</span></td>
                <td class="actions">
                    @if(in_array($r->status, ['draft', 'proposed']))
                        <form method="POST" action="{{ route('l6.recommendations.approve', $r->id) }}">@csrf <button class="btn small">Approuver</button></form>
                        <form method="POST" action="{{ route('l6.recommendations.reject', $r->id) }}">@csrf <button class="btn small danger">Rejeter</button></form>
                    @elseif($r->status === 'approved')
                        <form method="POST" action="{{ route('l6.recommendations.apply', $r->id) }}">@csrf <button class="btn small">Appliquer en L6</button></form>
                    @elseif($r->status === 'applied')
                        <form method="POST" action="{{ route('l6.recommendations.rollback', $r->id) }}">@csrf <button class="btn small danger">Rollback</button></form>
                        <form method="POST" action="{{ route('l6.recommendations.evaluate', $r->id) }}">@csrf <button class="btn small">Évaluer</button></form>
                    @endif
                </td>
            </tr>
            @if($r->action)
                <tr><td colspan="7"><details><summary>Action structurée (contrat d'export v{{ $r->version }})</summary>
                    <pre class="content">{{ json_encode($r->action, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) }}</pre>
                    <p class="hint">Export L2 (pull en lecture seule) : <code>GET {{ route('l6.api.strategies') }}?language={{ $r->language }}&amp;status=applied</code> — seuls <code>approved</code> et <code>applied</code> sont exposables.</p>
                </details></td></tr>
            @endif
        @empty
            <tr><td colspan="7" class="hint">Aucune recommandation.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>

<div class="card">
    <h2>Experiment Center</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Nom</th><th>Langue</th><th>Hypothèse</th><th>n min</th><th>Conclusion</th></tr></thead>
        <tbody>
        @forelse($experiments as $experiment)
            <tr>
                <td>{{ $experiment->id }}</td>
                <td>{{ $experiment->name }}</td>
                <td>{{ strtoupper($experiment->language ?? '-') }}</td>
                <td>{{ \Illuminate\Support\Str::limit($experiment->hypothesis, 80) }}</td>
                <td>{{ $experiment->min_sample }}</td>
                <td><span class="tag {{ $experiment->conclusion === 'confirmed' ? 'published' : ($experiment->conclusion === 'negative' ? 'failed' : 'scheduled') }}">{{ $experiment->conclusion }}</span></td>
            </tr>
        @empty
            <tr><td colspan="6" class="hint">Aucune expérience déclarée.</td></tr>
        @endforelse
        </tbody>
    </table>

    <form method="POST" action="{{ route('l6.experiments.store') }}" class="form-grid">
        @csrf
        <input name="name" placeholder="Nom de l'expérience" required>
        <select name="language"><option value="">—</option><option value="fr">fr</option><option value="ar">ar</option></select>
        <input name="hypothesis" placeholder="Hypothèse (ex : hook < 7 s améliore la rétention)" required>
        <input name="primary_metric" placeholder="Métrique principale (ex : averageViewPercentage)">
        <input name="baseline_desc" placeholder="Baseline (description)">
        <input name="variant_desc" placeholder="Variante (description)">
        <input name="min_sample" type="number" value="8" min="2" max="500" required>
        <button class="btn small">Déclarer</button>
    </form>
</div>
@endsection
