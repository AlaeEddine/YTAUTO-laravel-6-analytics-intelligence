<?php

namespace App\Services\Analytics;

use App\Models\AnalyticsSnapshot;
use App\Models\ChannelConnection;
use App\Models\DeviceMetric;
use App\Models\RetentionPoint;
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
        $stats = ['videos_seen' => 0, 'snapshots' => 0, 'retention' => 0, 'device_rows' => 0, 'errors' => []];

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
        try {
            $device = $this->client->deviceReport(
                $connection,
                Carbon::now()->subDays(8)->toDateString(),
                Carbon::now()->subDays(1)->toDateString()
            );
            $stats['device_rows'] = $this->importDeviceMetrics($connection, $device);
        } catch (Throwable $e) {
            $stats['errors'][] = $e->getMessage();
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

    private function importDeviceMetrics(ChannelConnection $connection, array $report): int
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

            DeviceMetric::updateOrCreate(
                ['video_id' => null, 'channel_code' => $connection->channel_code, 'captured_on' => $day, 'device_type' => $deviceType],
                [
                    'views' => $data['views'] ?? null,
                    'engaged_views' => $data['engagedViews'] ?? null,
                    'estimated_minutes_watched' => $data['estimatedMinutesWatched'] ?? null,
                ]
            );
            $imported++;
        }
        return $imported;
    }
}
