<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsSnapshot;
use App\Models\ChannelConnection;
use App\Models\LearningObservation;
use App\Models\ReachMetric;
use App\Models\Recommendation;
use App\Models\RetentionPoint;
use App\Models\VideoRow;
use App\Services\Autonomy\SystemStateService;
use App\Services\Support\SvgChart;
use App\Services\Thumbnails\MobileQualityService;
use Illuminate\Routing\Controller;

class DashboardController extends Controller
{
    public function index()
    {
        $videos = VideoRow::query();
        $snapshots = AnalyticsSnapshot::where('captured_on', '>=', now()->subDays(30));
        $ids = (clone $videos)->pluck('id');

        $kpi = [
            'videos' => (clone $videos)->count(),
            'snapshots' => $snapshots->count(),
            'views_30d' => (int) $snapshots->sum('views'),
            'minutes_30d' => (int) $snapshots->sum('estimated_minutes_watched'),
            'retention_points' => RetentionPoint::count(),
            'reach_rows' => ReachMetric::count(),
            'impressions' => (int) ReachMetric::sum('thumbnail_impressions'),
            'observations' => LearningObservation::count(),
            'recommendations_total' => Recommendation::count(),
            'recommendations_approved' => Recommendation::where('status', 'approved')->count(),
        ];

        // Comparaison FR/AR separee (jamais directe) + mobile par chaine.
        $mobile = app(MobileQualityService::class);
        $channels = [];
        foreach (['fr', 'ar'] as $code) {
            $channelIds = VideoRow::where('channel_code', $code)->pluck('id');
            $channels[$code] = [
                'views' => (int) AnalyticsSnapshot::whereIn('video_id', $channelIds)->where('captured_on', '>=', now()->subDays(30))->sum('views'),
                'impressions' => (int) ReachMetric::where('channel_code', $code)->sum('thumbnail_impressions'),
                'ctr' => ReachMetric::where('channel_code', $code)->avg('thumbnail_impressions_ctr'),
                'connection' => ChannelConnection::where('channel_code', $code)->first()?->status ?? 'inactive',
                'mobile' => $mobile->mobilePerformance($code, 30),
            ];
        }

        // Courbe de retention moyenne (moyenne des points par bucket).
        $retentionCurve = RetentionPoint::selectRaw('elapsed_ratio_bucket, AVG(audience_watch_ratio) m')
            ->where('audience_watch_ratio', '>', 0)
            ->groupBy('elapsed_ratio_bucket')
            ->orderBy('elapsed_ratio_bucket')
            ->get();

        $autonomy = app(SystemStateService::class)->snapshot();

        return view('l6.pages.dashboard', [
            'kpi' => $kpi,
            'channels' => $channels,
            'retentionSvg' => (new SvgChart())->line(
                $retentionCurve->pluck('elapsed_ratio_bucket')->all(),
                $retentionCurve->pluck('m')->all(),
                640, 200
            ),
            'recentRecommendations' => Recommendation::orderByDesc('id')->limit(6)->get(),
            'autonomy' => $autonomy,
        ]);
    }
}
