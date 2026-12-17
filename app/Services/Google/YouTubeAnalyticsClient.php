<?php

namespace App\Services\Google;

use App\Models\ApiEvent;
use App\Models\ChannelConnection;
use App\Services\Support\QuotaGuard;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * YouTubeAnalyticsClient — API Analytics v2 documentee (audit 2026-11).
 *
 * GET https://youtubeanalytics.googleapis.com/v2/reports
 *   ids=channel=={id}, startDate/endDate, metrics, dimensions, filters=video==ID
 *   (filtre video UNIQUE pour les rapports de retention), sort, maxResults.
 *
 * Combinaisons implementees (documentees comme valides) :
 *  - metriques ciblees par video/jour ;
 *  - retention : dimensions=elapsedVideoTimeRatio (100 points), metrics
 *    audienceWatchRatio,relativeRetentionPerformance ;
 *  - deviceType : dimensions=deviceType[,day], metrics views,engagedViews,
 *    estimatedMinutesWatched.
 * 1 requete = 1 unite de quota (documente) : chaque appel passe QuotaGuard.
 */
class YouTubeAnalyticsClient
{
    public function __construct(
        private readonly GoogleOAuthClient $oauth,
        private readonly QuotaGuard $quota,
    ) {
    }

    /**
     * @param array{metrics: string, dimensions?: ?string, filters?: ?string, startDate?: ?string, endDate?: ?string, sort?: ?string, maxResults?: ?int} $query
     */
    public function query(ChannelConnection $connection, array $query): array
    {
        $token = $this->oauth->validAccessToken($connection);
        $this->quota->consume($connection, 'analytics', 1);

        $params = array_filter([
            'ids' => 'channel=='.$connection->youtube_channel_id,
            'startDate' => $query['startDate'] ?? now()->subDays(7)->toDateString(),
            'endDate' => $query['endDate'] ?? now()->toDateString(),
            'metrics' => $query['metrics'],
            'dimensions' => $query['dimensions'] ?? null,
            'filters' => $query['filters'] ?? null,
            'sort' => $query['sort'] ?? null,
            'maxResults' => $query['maxResults'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $response = Http::timeout(30)
            ->withToken($token)
            ->acceptJson()
            ->get(config('ytauto.youtube.analytics_reports'), $params);

        $this->log($connection, 'reports.query', $response->status(), $params);

        if ($response->status() === 429 || in_array($response->status(), [500, 503], true)) {
            throw new RuntimeException('YouTube Analytics API indisponible/rate-limited (HTTP '.$response->status().') : reessai programme.');
        }

        if (! $response->successful()) {
            // 400 documente : "The query is not supported" (combinaison invalide).
            throw new RuntimeException('YouTube Analytics API erreur '.$response->status().' : '.mb_substr((string) $response->body(), 0, 300));
        }

        $rows = (array) ($response->json('rows') ?? []);
        $headers = collect((array) $response->json('columnHeaders', []))
            ->pluck('name')
            ->toArray();

        return ['headers' => $headers, 'rows' => $rows];
    }

    /** Metriques ciblees par video (jour J-1..J-3, fenetre documentee stable). */
    public function videoMetrics(ChannelConnection $connection, string $videoId, string $startDate, string $endDate): array
    {
        return $this->query($connection, [
            'metrics' => 'views,engagedViews,estimatedMinutesWatched,averageViewDuration,averageViewPercentage,likes,comments,shares,subscribersGained,subscribersLost',
            'dimensions' => 'day',
            'filters' => 'video=='.$videoId,
            'startDate' => $startDate,
            'endDate' => $endDate,
            'sort' => 'day',
        ]);
    }

    /**
     * Courbe de retention : 100 points de mesure documentes par video.
     * Filtre video UNIQUE (documente : les rapports de retention n'acceptent
     * qu'une seule video).
     */
    public function retentionCurve(ChannelConnection $connection, string $videoId): array
    {
        return $this->query($connection, [
            'metrics' => 'audienceWatchRatio,relativeRetentionPerformance',
            'dimensions' => 'elapsedVideoTimeRatio',
            'filters' => 'video=='.$videoId,
            'startDate' => now()->subDays(28)->toDateString(),
            'endDate' => now()->toDateString(),
        ]);
    }

    /** Rapport par type d'appareil (channel, jour). */
    public function deviceReport(ChannelConnection $connection, string $startDate, string $endDate): array
    {
        return $this->query($connection, [
            'metrics' => 'views,engagedViews,estimatedMinutesWatched',
            'dimensions' => 'deviceType,day',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'sort' => 'day,deviceType',
            'maxResults' => 200,
        ]);
    }

    /** Rapport par video (top videos) : maxResults <= 200 et sort obligatoires (documente). */
    public function topVideosReport(ChannelConnection $connection, string $startDate, string $endDate, int $limit = 200): array
    {
        return $this->query($connection, [
            'metrics' => 'views,estimatedMinutesWatched,averageViewDuration,averageViewPercentage,likes,comments,shares,subscribersGained',
            'dimensions' => 'video',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'sort' => '-views',
            'maxResults' => min(200, max(1, $limit)),
        ]);
    }

    /** Sources de trafic par jour (channel). Combinaison verifiee en lecture reelle. */
    public function trafficSourceReport(ChannelConnection $connection, string $startDate, string $endDate): array
    {
        return $this->query($connection, [
            'metrics' => 'views,estimatedMinutesWatched',
            'dimensions' => 'day,insightTrafficSourceType',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'sort' => 'day,-views',
            'maxResults' => 200,
        ]);
    }

    /** Lieux de lecture par jour (channel). Combinaison verifiee en lecture reelle. */
    public function playbackLocationReport(ChannelConnection $connection, string $startDate, string $endDate): array
    {
        return $this->query($connection, [
            'metrics' => 'views,estimatedMinutesWatched',
            'dimensions' => 'day,insightPlaybackLocationType',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'sort' => 'day,-views',
            'maxResults' => 200,
        ]);
    }

    /**
     * Geographie (country, fenetre agregee). La combinaison day+country a ete testee
     * et refusee par l'API (400) ; on collecte une fenetre stable agregee avec provenance.
     */
    public function geographyReport(ChannelConnection $connection, string $startDate, string $endDate): array
    {
        return $this->query($connection, [
            'metrics' => 'views,estimatedMinutesWatched,averageViewDuration,averageViewPercentage,subscribersGained',
            'dimensions' => 'country',
            'startDate' => $startDate,
            'endDate' => $endDate,
            'sort' => '-views',
            'maxResults' => 200,
        ]);
    }

    private function log(ChannelConnection $connection, string $event, int $status, array $params): void
    {
        ApiEvent::create([
            'scope' => 'analytics.'.$connection->channel_code,
            'event' => $event,
            'http_status' => $status,
            'context' => mb_substr(json_encode($params), 0, 500), // aucun secret
            'created_at' => now(),
        ]);
    }
}
