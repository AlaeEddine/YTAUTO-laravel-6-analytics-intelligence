@extends('l6.layout')
@section('title', 'Vue générale')

@section('content')
<div class="page-head">
    <h1>Vue générale — Analytics Intelligence Center</h1>
    <div>
        <span class="tag {{ ($autonomy['healthy'] ?? false) ? 'connected' : 'error' }}">{{ ($autonomy['healthy'] ?? false) ? 'autonomy:healthy' : 'autonomy:degraded' }}</span>
        <a class="btn small" href="{{ route('l6.connections') }}">Connexions Google</a>
    </div>
</div>

<div class="card">
    <h2>Autonomie L6 (état réel)</h2>
    <table class="tbl">
        <tr><th>Scheduler heartbeat</th><td>{{ $autonomy['autonomy']['scheduler_heartbeat'] ?? '—' }}</td></tr>
        <tr><th>Orchestrator last</th><td>{{ $autonomy['autonomy']['orchestrator_last']['status'] ?? '—' }} @ {{ $autonomy['autonomy']['orchestrator_last']['finished_at'] ?? '—' }}</td></tr>
        <tr><th>Analytics FR / AR</th><td>{{ $autonomy['autonomy']['analytics_last_fr']['status'] ?? '—' }} / {{ $autonomy['autonomy']['analytics_last_ar']['status'] ?? '—' }}</td></tr>
        <tr><th>Reporting FR / AR</th><td>{{ $autonomy['autonomy']['reporting_last_fr']['status'] ?? '—' }} / {{ $autonomy['autonomy']['reporting_last_ar']['status'] ?? '—' }}</td></tr>
        <tr><th>Learning</th><td>{{ $autonomy['autonomy']['learning_last']['status'] ?? '—' }} @ {{ $autonomy['autonomy']['learning_last']['finished_at'] ?? '—' }}</td></tr>
        <tr><th>Asset analysis</th><td>{{ $autonomy['autonomy']['asset_analysis_last']['status'] ?? '—' }} @ {{ $autonomy['autonomy']['asset_analysis_last']['finished_at'] ?? '—' }}</td></tr>
        <tr><th>Strategy eval / apply</th><td>{{ $autonomy['autonomy']['strategy_eval_last']['status'] ?? '—' }} / {{ $autonomy['autonomy']['strategy_apply_last']['status'] ?? '—' }}</td></tr>
        <tr><th>Export L2 readiness</th><td>{{ $autonomy['autonomy']['export_last']['status'] ?? '—' }} @ {{ $autonomy['autonomy']['export_last']['finished_at'] ?? '—' }}</td></tr>
        <tr><th>Queue pending/reserved/failed</th><td>{{ $autonomy['queue']['pending'] ?? '?' }} / {{ $autonomy['queue']['reserved'] ?? '?' }} / {{ $autonomy['queue']['failed'] ?? '?' }}</td></tr>
    </table>
    <p class="hint">"Healthy" exige heartbeat scheduler récent et pas de file bloquée avec échecs. Un job dispatché n'est pas un job terminé.</p>
</div>

<div class="kpis">
    @foreach([
        'Vidéos suivies' => [$kpi['videos'], ''],
        'Vues (30 j)' => [$kpi['views_30d'], ''],
        'Minutes regardées (30 j)' => [$kpi['minutes_30d'], ''],
        'Points de rétention' => [$kpi['retention_points'], ''],
        'Impressions miniatures' => [$kpi['impressions'], ''],
        'Observations' => [$kpi['observations'], ''],
        'Recommandations' => [$kpi['recommendations_total'], ''],
        'Approuvées' => [$kpi['recommendations_approved'], ''],
    ] as $label => [$value])
        <div class="kpi">
            <div class="kpi-value">{{ number_format($value, 0, ',', ' ') }}</div>
            <div class="kpi-label">{{ $label }}</div>
        </div>
    @endforeach
</div>

<div class="grid2">
    <div class="card">
        <h2>Chaîne FR</h2>
        <table class="tbl">
            <tr><th>Connexion Google</th><td><span class="tag {{ $channels['fr']['connection'] }}">{{ $channels['fr']['connection'] }}</span></td></tr>
            <tr><th>Vues (30 j)</th><td>{{ number_format($channels['fr']['views']) }} <span class="hint">[measured]</span></td></tr>
            <tr><th>Impressions / CTR</th><td>{{ number_format($channels['fr']['impressions']) }} / {{ $channels['fr']['ctr'] ?? '—' }} % <span class="hint">[measured]</span></td></tr>
            <tr><th>Part MOBILE</th><td>{{ $channels['fr']['mobile']['mobile_views_share'] ?? '—' }} <span class="hint">[measured deviceType]</span></td></tr>
        </table>
    </div>
    <div class="card">
        <h2>Chaîne AR</h2>
        <table class="tbl">
            <tr><th>Connexion Google</th><td><span class="tag {{ $channels['ar']['connection'] }}">{{ $channels['ar']['connection'] }}</span></td></tr>
            <tr><th>Vues (30 j)</th><td>{{ number_format($channels['ar']['views']) }} <span class="hint">[measured]</span></td></tr>
            <tr><th>Impressions / CTR</th><td>{{ number_format($channels['ar']['impressions']) }} / {{ $channels['ar']['ctr'] ?? '—' }} % <span class="hint">[measured]</span></td></tr>
            <tr><th>Part MOBILE</th><td>{{ $channels['ar']['mobile']['mobile_views_share'] ?? '—' }} <span class="hint">[measured deviceType]</span></td></tr>
        </table>
        <p class="hint">Comparaisons FR/AR toujours séparées (segmentation par langue — jamais transposées).</p>
    </div>
</div>

<div class="card">
    <h2>Courbe de rétention moyenne (toutes vidéos, 100 points) [measured]</h2>
    {!! $retentionSvg !!}
    <p class="hint">Dimension <code>elapsedVideoTimeRatio</code> : 100 points par vidéo (API Analytics).
    La dimension <code>deviceType</code> permet la segmentation par appareil, PAS la mesure des pixels des écrans.</p>
</div>

<div class="card">
    <h2>Dernières recommandations</h2>
    <table class="tbl">
        <thead><tr><th>#</th><th>Stratégie</th><th>Langue</th><th>Confiance</th><th>Échantillon</th><th>Statut</th></tr></thead>
        <tbody>
        @forelse($recentRecommendations as $r)
            <tr>
                <td>{{ $r->id }}</td>
                <td><code>{{ $r->strategy_key }}</code></td>
                <td>{{ strtoupper($r->language ?? '-') }}</td>
                <td>{{ $r->confidence }}</td>
                <td>{{ $r->sample_size }} vidéos</td>
                <td><span class="tag {{ $r->status }}">{{ $r->status }}</span></td>
            </tr>
        @empty
            <tr><td colspan="6" class="hint">Aucune recommandation : lancez <code>l6:learning:run</code> puis <code>l6:recommendations:generate</code>.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
@endsection
