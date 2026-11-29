@extends('l6.layout')
@section('title', 'Thumbnail Intelligence')

@section('content')
<h1>Thumbnail Intelligence — comparaison interprétable</h1>
<p class="hint">
    Contraste mesuré localement (GD) vs CTR <strong>réel</strong> des rapports reach.
    Une miniature à CTR élevé mais rétention faible n'est pas automatiquement optimale (cohérence à analyser).
    Scores techniques = <span class="tag failed">simulation</span>, jamais des mesures YouTube.
</p>

<table class="tbl">
    <thead><tr><th>Vidéo</th><th>Langue</th><th>Contraste RMS [mesuré local]</th><th>Downscale 320×180 (rétention contraste)</th><th>Impressions [measured]</th><th>CTR [measured]</th><th>Score [simulation]</th></tr></thead>
    <tbody>
    @forelse($rows as $row)
        <tr>
            <td><a href="{{ route('l6.videos.show', $row['video_id']) }}">#{{ $row['video_id'] }} {{ \Illuminate\Support\Str::limit($row['title'] ?? '—', 32) }}</a></td>
            <td>{{ strtoupper($row['language'] ?? '-') }}</td>
            <td>{{ $row['contrast'] ?? '—' }}</td>
            <td>{{ $row['downscale'] ?? '—' }}</td>
            <td>{{ $row['impressions'] !== null ? number_format((float) $row['impressions']) : '—' }}</td>
            <td>{{ $row['ctr'] ?? '—' }}</td>
            <td>{{ $row['score'] ?? '—' }}</td>
        </tr>
    @empty
        <tr><td colspan="7" class="hint">Aucune analyse : lancez <code>l6:thumbnails:analyze</code> (et <code>l6:reporting:sync</code> pour les impressions/CTR).</td></tr>
    @endforelse
    </tbody>
</table>
@endsection
