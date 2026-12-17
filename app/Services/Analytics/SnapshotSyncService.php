<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsSnapshot;
use App\Models\ChannelConnection;
use App\Models\DeviceMetric;
use App\Models\GeographyMetric;
use App\Models\PlaybackLocationMetric;
use App\Models\RetentionPoint;
use App\Models\TrafficSourceMetric;
use App\Models\VideoRow;
use App\Services\Google\YouTubeAnalyticsClient;
use App\Services\Support\VideoUniverseService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SnapshotSyncService — collecte intelligente (§7.4) :
 *  - fenetres temporelles stable (J-3..J-1 : donnees figees par YouTube) ;
 *  - curseurs par chaine (pas de refonte systematique des requetes) ;
 *  - metriques ciblees, retention (100 points), deviceType ;
 *  - reprise des journees manquantes (backfill initial J-30..J-3) ;
 *  - import idempotent (upsert par (video, jour)).
 */
class SnapshotSyncService
{
    public function __construct(
        private readonly YouTubeAnalyticsClient $client,
        private readonly VideoUniverseService $universe,
    ) {
    }

    /** Synchronise une chaine (fr|ar). */
    public function syncChannel(ChannelConnection $connection, int $daysBack = 3): array
    {
        $stats = [
            'videos_seen' => 0, 'snapshots' => 0, 'retention' => 0, 'device_rows' => 0,
            'traffic_rows' => 0, 'playback_rows' => 0, 'geography_rows' => 0, 'errors' => [],
        ];

        // 1) Univers video : uploads L4 publies de la chaine.
        $channel = DB::table('l4_channels')->where('code', $connection->channel_code)->first();
        $uploads = DB::table('l4_uploads')
            ->where('channel_id', $channel->id ?? 0)
            ->whereIn('status', ['published'])
            ->whereNotNull('youtube_video_id')
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        foreach ($uploads as $upload) {
            $video = $this->universe->registerUpload($upload, $channel ?? (object) ['code' => $connection->channel_code, 'default_language' => null]);
            $stats['videos_seen']++;

            try {
                // 2) Metriques ciblees par jour (idempotent : upsert par jour).
                $start = Carbon::now()->subDays($daysBack + 1)->toDateString();
                $end = Carbon::now()->subDays(1)->toDateString();
                $report = $this->client->videoMetrics($connection, (string) $upload->youtube_video_id, $start, $end);
                $stats['snapshots'] += $this->importSnapshots($video, $report, $connection->channel_code, $start, $end);

                // 3) Courbe de retention (une fois par video, quand assez de vues).
                $latest = $video->snapshots()->latest('captured_on')->first();
                if ($latest && (int) ($latest->views ?? 0) >= 20 && $video->retentionPoints()->count() === 0) {
                    $curve = $this->client->retentionCurve($connection, (string) $upload->youtube_video_id);
                    $stats['retention'] += $this->importRetention($video, $curve);
                }
            } catch (Throwable $e) {
                $stats['errors'][] = $e->getMessage();
                Log::warning('[L6] Erreur sync video '.$upload->id.' : '.$e->getMessage());
            }
        }

        // 4) Rapport par appareil (chaine entiere, fenetre glissante).
        $channelStart = Carbon::now()->subDays(max(8, $daysBack + 1))->toDateString();
        $channelEnd = Carbon::now()->subDays(1)->toDateString();
        $observedAt = now()->toIso8601String();

        try {
            $device = $this->client->deviceReport($connection, $channelStart, $channelEnd);
            $stats['device_rows'] = $this->importDeviceMetrics($connection, $device, $observedAt, $channelStart, $channelEnd);
        } catch (Throwable $e) {
            $stats['errors'][] = 'device:'.$e->getMessage();
        }

        // 5) Sources de trafic (channel/day) - verifiees supportees.
        try {
            $traffic = $this->client->trafficSourceReport($connection, $channelStart, $channelEnd);
            $stats['traffic_rows'] = $this->importTrafficMetrics($connection, $traffic, $observedAt, $channelStart, $channelEnd);
        } catch (Throwable $e) {
            $stats['errors'][] = 'traffic:'.$e->getMessage();
        }

        // 6) Lieux de lecture (channel/day) - verifiees supportees.
        try {
            $playback = $this->client->playbackLocationReport($connection, $channelStart, $channelEnd);
            $stats['playback_rows'] = $this->importPlaybackLocationMetrics($connection, $playback, $observedAt, $channelStart, $channelEnd);
        } catch (Throwable $e) {
            $stats['errors'][] = 'playback:'.$e->getMessage();
        }

        // 7) Geographie (country, fenetre agregee). day+country refuse par l'API (400) lors du probe.
        try {
            $geo = $this->client->geographyReport($connection, $channelStart, $channelEnd);
            $stats['geography_rows'] = $this->importGeographyMetrics($connection, $geo, $observedAt, $channelStart, $channelEnd);
        } catch (Throwable $e) {
            $stats['errors'][] = 'geography:'.$e->getMessage();
        }

        $connection->last_sync_at = now();
        $connection->save();

        return $stats;
    }

    /** Metiques demandees a YouTube Analytics v2 par video/jour. */
    private const VIDEO_METRICS = [
        'views', 'engagedViews', 'estimatedMinutesWatched', 'averageViewDuration',
        'averageViewPercentage', 'likes', 'comments', 'shares',
        'subscribersGained', 'subscribersLost',
    ];

    private function importSnapshots(
        VideoRow $video,
        array $report,
        string $channelCode,
        string $startDate,
        string $endDate
    ): int {
        $imported = 0;
        // headers : day, views, engagedViews, ... (ordre de la requete)
        $headers = $report['headers'];
        $available = array_values(array_intersect(self::VIDEO_METRICS, $headers));
        $unavailable = array_values(array_diff(self::VIDEO_METRICS, $headers));
        $observedAt = now();

        foreach ($report['rows'] as $row) {
            $data = array_combine($headers, array_pad((array) $row, count($headers), null));
            $day = substr((string) ($data['day'] ?? ''), 0, 10);
            if ($day === '') {
                continue;
            }

            // Backfill "newest wins" : un rapport plus ancien rejoue ne doit
            // jamais ecraser une mesure plus recente du meme (video, jour).
            $existing = AnalyticsSnapshot::where('video_id', $video->id)
                ->where('captured_on', $day)
                ->first();
            if ($existing && isset($existing->raw['observed_at'])) {
                $previous = Carbon::parse($existing->raw['observed_at']);
                if (! $observedAt->isAfter($previous)) {
                    continue;
                }
            }

            AnalyticsSnapshot::updateOrCreate(
                ['video_id' => $video->id, 'captured_on' => $day],
                [
                    // Brut exact de l'API : preclude toute confusion entre
                    // "metrique absente" et "valeur zero", et conserve la
                    // fenetre d'observation reellement retournee.
                    'raw' => [
                        'source' => 'youtube_analytics.reports/v2',
                        'channel_code' => $channelCode,
                        'youtube_video_id' => $video->youtube_video_id,
                        'headers' => $headers,
                        'row' => $data,
                        'metrics_available' => $available,
                        'metrics_unavailable' => $unavailable,
                        'observed_at' => $observedAt->toIso8601String(),
                        'timezone' => $observedAt->timezoneName,
                        'observation_window' => ['start' => $startDate, 'end' => $endDate],
                    ],
                    'views' => $data['views'] ?? null,
                    'engaged_views' => $data['engagedViews'] ?? null,
                    'estimated_minutes_watched' => $data['estimatedMinutesWatched'] ?? null,
                    'average_view_duration_seconds' => $data['averageViewDuration'] ?? null,
                    'average_view_percentage' => $data['averageViewPercentage'] ?? null,
                    'likes' => $data['likes'] ?? null,
                    'comments' => $data['comments'] ?? null,
                    'shares' => $data['shares'] ?? null,
                    'subscribers_gained' => $data['subscribersGained'] ?? null,
                    'subscribers_lost' => $data['subscribersLost'] ?? null,
                ]
            );
            $imported++;
        }
        return $imported;
    }

    private function importRetention(VideoRow $video, array $curve): int
    {
        $imported = 0;
        $headers = $curve['headers'];
        $today = now()->toDateString();

        foreach ($curve['rows'] as $row) {
            $data = array_combine($headers, array_pad((array) $row, count($headers), null));
            $bucket = (int) round((float) ($data['elapsedVideoTimeRatio'] ?? 0) * 100);
            if ($bucket < 1 || $bucket > 100) {
                continue;
            }

            RetentionPoint::updateOrCreate(
                ['video_id' => $video->id, 'captured_on' => $today, 'elapsed_ratio_bucket' => $bucket],
                [
                    'audience_watch_ratio' => $data['audienceWatchRatio'] ?? null,
                    'relative_retention_performance' => $data['relativeRetentionPerformance'] ?? null,
                ]
            );
            $imported++;
        }
        return $imported;
    }

    private function importDeviceMetrics(ChannelConnection $connection, array $report, string $observedAt, string $startDate, string $endDate): int
    {
        $imported = 0;
        $headers = $report['headers'];
        foreach ($report['rows'] as $row) {
            $data = array_combine($headers, array_pad((array) $row, count($headers), null));
            $day = substr((string) ($data['day'] ?? ''), 0, 10);
            $deviceType = (string) ($data['deviceType'] ?? '');
            if ($day === '' || $deviceType === '') {
                continue;
            }
            if (! $this->isNewerObservation(DeviceMetric::where(['video_id' => null, 'channel_code' => $connection->channel_code, 'captured_on' => $day, 'device_type' => $deviceType])->value('raw'), $observedAt)) {
                continue;
            }
            DeviceMetric::updateOrCreate(
                ['video_id' => null, 'channel_code' => $connection->channel_code, 'captured_on' => $day, 'device_type' => $deviceType],
                [
                    'views' => $this->metricOrNull($data, 'views', $headers),
                    'engaged_views' => $this->metricOrNull($data, 'engagedViews', $headers),
                    'estimated_minutes_watched' => $this->metricOrNull($data, 'estimatedMinutesWatched', $headers),
                    'raw' => $this->rawMeta($connection->channel_code, $headers, $data, $observedAt, $startDate, $endDate, 'deviceType,day'),
                ]
            );
            $imported++;
        }
        return $imported;
    }

    private function importTrafficMetrics(ChannelConnection $connection, array $report, string $observedAt, string $startDate, string $endDate): int
    {
        $imported = 0;
        $headers = $report['headers'];
        foreach ($report['rows'] as $row) {
            $data = array_combine($headers, array_pad((array) $row, count($headers), null));
            $day = substr((string) ($data['day'] ?? ''), 0, 10);
            $type = (string) ($data['insightTrafficSourceType'] ?? '');
            if ($day === '' || $type === '') {
                continue;
            }
            $key = ['channel_code' => $connection->channel_code, 'captured_on' => $day, 'traffic_source_type' => $type];
            if (! $this->isNewerObservation(TrafficSourceMetric::where($key)->value('raw'), $observedAt)) {
                continue;
            }
            TrafficSourceMetric::updateOrCreate($key, [
                'views' => $this->metricOrNull($data, 'views', $headers),
                'estimated_minutes_watched' => $this->metricOrNull($data, 'estimatedMinutesWatched', $headers),
                'raw' => $this->rawMeta($connection->channel_code, $headers, $data, $observedAt, $startDate, $endDate, 'day,insightTrafficSourceType'),
            ]);
            $imported++;
        }
        return $imported;
    }

    private function importPlaybackLocationMetrics(ChannelConnection $connection, array $report, string $observedAt, string $startDate, string $endDate): int
    {
        $imported = 0;
        $headers = $report['headers'];
        foreach ($report['rows'] as $row) {
            $data = array_combine($headers, array_pad((array) $row, count($headers), null));
            $day = substr((string) ($data['day'] ?? ''), 0, 10);
            $type = (string) ($data['insightPlaybackLocationType'] ?? '');
            if ($day === '' || $type === '') {
                continue;
            }
            $key = ['channel_code' => $connection->channel_code, 'captured_on' => $day, 'playback_location_type' => $type];
            if (! $this->isNewerObservation(PlaybackLocationMetric::where($key)->value('raw'), $observedAt)) {
                continue;
            }
            PlaybackLocationMetric::updateOrCreate($key, [
                'views' => $this->metricOrNull($data, 'views', $headers),
                'estimated_minutes_watched' => $this->metricOrNull($data, 'estimatedMinutesWatched', $headers),
                'raw' => $this->rawMeta($connection->channel_code, $headers, $data, $observedAt, $startDate, $endDate, 'day,insightPlaybackLocationType'),
            ]);
            $imported++;
        }
        return $imported;
    }

    private function importGeographyMetrics(ChannelConnection $connection, array $report, string $observedAt, string $startDate, string $endDate): int
    {
        $imported = 0;
        $headers = $report['headers'];
        foreach ($report['rows'] as $row) {
            $data = array_combine($headers, array_pad((array) $row, count($headers), null));
            $country = (string) ($data['country'] ?? '');
            if ($country === '') {
                continue;
            }
            $key = ['channel_code' => $connection->channel_code, 'window_start' => $startDate, 'window_end' => $endDate, 'country' => $country];
            if (! $this->isNewerObservation(GeographyMetric::where($key)->value('raw'), $observedAt)) {
                continue;
            }
            GeographyMetric::updateOrCreate($key, [
                'views' => $this->metricOrNull($data, 'views', $headers),
                'estimated_minutes_watched' => $this->metricOrNull($data, 'estimatedMinutesWatched', $headers),
                'average_view_duration_seconds' => $this->metricOrNull($data, 'averageViewDuration', $headers),
                'average_view_percentage' => $this->metricOrNull($data, 'averageViewPercentage', $headers),
                'subscribers_gained' => $this->metricOrNull($data, 'subscribersGained', $headers),
                'raw' => $this->rawMeta($connection->channel_code, $headers, $data, $observedAt, $startDate, $endDate, 'country', [
                    'note' => 'day+country refused by YouTube Analytics API (400) during probe; aggregated window stored.',
                ]),
            ]);
            $imported++;
        }
        return $imported;
    }

    private function isNewerObservation(mixed $raw, string $observedAt): bool
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }
        $previous = is_array($raw) ? ($raw['observed_at'] ?? null) : null;
        if (! is_string($previous) || $previous === '') {
            return true;
        }
        try {
            return Carbon::parse($observedAt)->isAfter(Carbon::parse($previous));
        } catch (Throwable) {
            return true;
        }
    }

    private function metricOrNull(array $data, string $metric, array $headers): mixed
    {
        return in_array($metric, $headers, true) ? ($data[$metric] ?? null) : null;
    }

    private function rawMeta(string $channelCode, array $headers, array $data, string $observedAt, string $startDate, string $endDate, string $dimensions, array $extra = []): array
    {
        return array_merge([
            'source' => 'youtube_analytics.reports/v2',
            'channel_code' => $channelCode,
            'dimensions' => $dimensions,
            'headers' => $headers,
            'row' => $data,
            'observed_at' => $observedAt,
            'observation_window' => ['start' => $startDate, 'end' => $endDate],
        ], $extra);
    }
}
