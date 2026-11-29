@extends('l6.layout')
@section('title', 'Fiche vidéo #'.$video->id)

@section('content')
<div class="page-head">
    <h1>{{ $video->title ?? 'Vidéo #'.$video->id }}</h1>
    <a href="{{ $video->youtube_url ?? '#' }}" rel="noopener nofollow" target="_blank" class="btn small">Voir sur YouTube</a>
</div>
<p class="hint">
    Chaîne {{ strtoupper($video->channel_code) }} · langue {{ strtoupper($video->language ?? '-') }} ·
    publiée {{ $video->published_at?->format('d/m/Y H:i') ?? '—' }} · upload L4 #{{ $video->upload_id }} ·
    durée {{ $video->features['duration_seconds'] ?? '?' }} s
</p>

<div class="grid2">
    <div class="card">
        <h2>Performances [measured]</h2>
        <table class="tbl">
            <tr><th>Vues (dernier jour)</th><td>{{ number_format((float) ($latest->views ?? 0)) }}</td></tr>
            <tr><th>Vues engageées</th><td>{{ number_format((float) ($latest->engaged_views ?? 0)) }}</td></tr>
            <tr><th>Durée moyenne de vue</th><td>{{ $latest->average_view_duration_seconds ?? '—' }} s</td></tr>
            <tr><th>% moyen regardé</th><td>{{ $latest->average_view_percentage ?? '—' }} %</td></tr>
            <tr><th>J'aime / commentaires / partages</th><td>{{ $latest->likes ?? '—' }} / {{ $latest->comments ?? '—' }} / {{ $latest->shares ?? '—' }}</td></tr>
            <tr><th>Abonnés gagnés / perdus</th><td>{{ $latest->subscribers_gained ?? '—' }} / {{ $latest->subscribers_lost ?? '—' }}</td></tr>
        </table>
        <h3>Portée de miniature [measured]</h3>
        <table class="tbl">
            <tr><th>Impressions</th><td>{{ number_format((float) ($reach->thumbnail_impressions ?? 0)) }}</td></tr>
            <tr><th>CTR</th><td>{{ $reach->thumbnail_impressions_ctr ?? '—' }} %</td></tr>
        </table>
        @if(! $reach)
            <p class="hint">Rapport reach non encore disponible : aucune valeur inventée.</p>
        @endif
    </div>

    <div class="card">
        <h2>Rétention [measured]</h2>
        {!! $retentionSvg !!}
        <table class="tbl">
            <tr><th>Rétention initiale</th><td>{{ $retentionAnalysis['initial_retention'] ?? '—' }}</td></tr>
            <tr><th>Chute initiale (~5 %)</th><td>{{ $retentionAnalysis['first_minute_drop'] ?? '—' }}</td></tr>
            @if($retentionAnalysis['biggest_drop'])
                <tr><th>Plus grande chute</th><td>bucket {{ $retentionAnalysis['biggest_drop']['bucket'] }} (−{{ round($retentionAnalysis['biggest_drop']['delta'], 3) }})
                    @isset($retentionAnalysis['biggest_drop']['l3_section']) — section L3 : {{ $retentionAnalysis['biggest_drop']['l3_section']['label'] }} @endisset</td></tr>
            @endif
            <tr><th>Rétention finale</th><td>{{ $retentionAnalysis['final_retention'] ?? '—' }}</td></tr>
        </table>
        @foreach($retentionAnalysis['warnings'] as $warning)
            <p class="hint">{{ $warning }}</p>
        @endforeach
    </div>
</div>

<div class="grid2">
    <div class="card">
        <h2>Qualité mobile</h2>
        <table class="tbl">
            <tr><th>Performances MOBILE [measured]</th><td>{{ collect($mobilePerf['mobile'])->sum('views') }} vues · {{ collect($mobilePerf['mobile'])->sum('engaged_views') }} vues engagées</td></tr>
            <tr><th>Score lisibilité [simulation]</th><td>{{ $scores->firstWhere('score_key', 'mobile_readability')?->value ?? 'non calculé' }}</td></tr>
        </table>
        <p class="hint">{{ $mobilePerf['warning'] ?? '' }}</p>
    </div>

    <div class="card">
        <h2>Scores (versionnés, recalculables)</h2>
        <table class="tbl">
            <thead><tr><th>Score</th><th>Valeur</th><th>Base</th><th>Version</th></tr></thead>
            <tbody>
            @forelse($scores as $score)
                <tr>
                    <td><code>{{ $score->score_key }}</code></td>
                    <td>{{ $score->value }}</td>
                    <td><span class="tag {{ $score->basis === 'measured' ? 'published' : ($score->basis === 'simulation' ? 'failed' : 'scheduled') }}">{{ $score->basis }}</span></td>
                    <td>{{ $score->version }}</td>
                </tr>
            @empty
                <tr><td colspan="4" class="hint">Aucun score : lancez <code>l6:thumbnails:analyze</code>.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

<div class="card">
    <h2>Caractéristiques éditoriales réelles (L1-L3) et qualité</h2>
    <div class="grid2">
        <table class="tbl">
            <tr><th>Hook (1re phrase L2)</th><td>{{ $video->features['hook_length_chars'] ?? '—' }} caractères</td></tr>
            <tr><th>Longueur script</th><td>{{ $video->features['script_length_chars'] ?? '—' }} caractères</td></tr>
            <tr><th>CTA présent</th><td>{{ ($video->features['cta_present'] ?? null) === true ? 'oui' : (($video->features['cta_present'] ?? null) === false ? 'non' : 'non documenté') }}</td></tr>
            <tr><th>Salaire présenté</th><td>{{ ($video->features['salary_disclosed'] ?? null) === true ? 'oui' : 'non' }}</td></tr>
            <tr><th>Voix / avatar L3</th><td>{{ $video->features['voice'] ?? '—' }} / {{ $video->features['avatar'] ?? '—' }}</td></tr>
        </table>
        <table class="tbl">
            <tr><th>Qualité technique</th><td>
                @if($quality?->technical['available'] ?? false)
                    {{ $quality->technical['resolution'] }} · {{ $quality->technical['codec'] }} · {{ $quality->technical['duration_seconds'] }} s [ffprobe]
                @else
                    <span class="hint">{{ $quality?->technical['reason'] ?? 'indisponible (déclaré)' }}</span>
                @endif
            </td></tr>
            <tr><th>Score éditorial [calculated]</th><td>{{ $quality?->score['editorial']['value'] ?? '—' }}</td></tr>
        </table>
    </div>
</div>
@endsection
