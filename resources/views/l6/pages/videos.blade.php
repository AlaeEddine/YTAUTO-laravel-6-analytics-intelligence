@extends('l6.layout')
@section('title', 'Vidéos')

@section('content')
<div class="page-head">
    <h1>Vidéos suivies (univers L6 : lecture L4 + corrélation L1-L3)</h1>
    <div>
        <a class="btn small" href="{{ route('l6.videos') }}">Toutes</a>
        <a class="btn small" href="{{ route('l6.videos', ['language' => 'fr']) }}">FR</a>
        <a class="btn small" href="{{ route('l6.videos', ['language' => 'ar']) }}">AR</a>
    </div>
</div>

<table class="tbl">
    <thead><tr><th>#</th><th>Upload L4</th><th>Ch.</th><th>Langue</th><th>Titre</th><th>Publiée</th><th>Snapshots</th><th>Rétention</th><th></th></tr></thead>
    <tbody>
    @forelse($videos as $video)
        @php($snaps = \App\Models\AnalyticsSnapshot::where('video_id', $video->id)->count())
        @php($ret = \App\Models\RetentionPoint::where('video_id', $video->id)->count())
        <tr>
            <td>{{ $video->id }}</td>
            <td>{{ $video->upload_id }}</td>
            <td>{{ strtoupper($video->channel_code) }}</td>
            <td>{{ strtoupper($video->language ?? '-') }}</td>
            <td>{{ \Illuminate\Support\Str::limit($video->title ?? '-', 44) }}</td>
            <td>{{ $video->published_at?->format('d/m/Y') ?? '—' }}</td>
            <td>{{ $snaps }}</td>
            <td>{{ $ret }} pts</td>
            <td><a class="btn small" href="{{ route('l6.videos.show', $video->id) }}">Fiche</a></td>
        </tr>
    @empty
        <tr><td colspan="9" class="hint">Aucune vidéo : vérifiez la connexion L4 et lancez <code>l6:analytics:sync</code>.</td></tr>
    @endforelse
    </tbody>
</table>
{{ $videos->links() }}
@endsection
