<?php

namespace App\Http\Controllers;

use App\Models\AnalyticsSnapshot;
use App\Models\ReachMetric;
use App\Models\RetentionPoint;
use App\Models\ThumbnailAnalysis;
use App\Models\VideoAnalysis;
use App\Models\VideoRow;
use App\Models\VideoScore;
use App\Services\Analytics\RetentionAnalysisService;
use App\Services\Support\SvgChart;
use App\Services\Thumbnails\MobileQualityService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Video Intelligence (§11.3) : fiche par video. */
class VideosController extends Controller
{
    public function index(Request $request)
    {
        $language = $request->string('language', '');
        $videos = VideoRow::when($language->isNotEmpty(), fn ($q) => $q->where('language', (string) $language))
            ->orderByDesc('published_at')
            ->paginate(40);

        return view('l6.pages.videos', ['videos' => $videos, 'language' => (string) $language]);
    }

    public function show(int $videoId, RetentionAnalysisService $retention, MobileQualityService $mobile)
    {
        $video = VideoRow::with('thumbnailAnalysis')->findOrFail($videoId);

        $snapshots = AnalyticsSnapshot::where('video_id', $video->id)->orderBy('captured_on')->get();
        $reach = ReachMetric::where('youtube_video_id', $video->youtube_video_id)->orderByDesc('captured_on')->get();
        $retentionPoints = RetentionPoint::where('video_id', $video->id)->orderBy('elapsed_ratio_bucket')->get();

        return view('l6.pages.video', [
            'video' => $video,
            'snapshots' => $snapshots,
            'latest' => $snapshots->last(),
            'reach' => $reach->first(),
            'retentionAnalysis' => $retention->analyze($video),
            'retentionSvg' => (new SvgChart())->line(
                $retentionPoints->pluck('elapsed_ratio_bucket')->all(),
                $retentionPoints->pluck('audience_watch_ratio')->map(fn ($v) => (float) $v)->all(),
                640, 220
            ),
            'mobilePerf' => $mobile->videoMobilePerformance($video),
            'scores' => VideoScore::where('video_id', $video->id)->get(),
            'quality' => VideoAnalysis::where('video_id', $video->id)->first(),
        ]);
    }
}
