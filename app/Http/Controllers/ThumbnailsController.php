<?php

namespace App\Http\Controllers;

use App\Models\ReachMetric;
use App\Models\ThumbnailAnalysis;
use App\Services\Support\SvgChart;
use Illuminate\Routing\Controller;

/** Thumbnail Intelligence (§11.4). */
class ThumbnailsController extends Controller
{
    public function index()
    {
        $analyses = ThumbnailAnalysis::join('l6_videos', 'l6_videos.id', '=', 'l6_thumbnail_analyses.video_id')
            ->select('l6_thumbnail_analyses.*', 'l6_videos.title', 'l6_videos.language', 'l6_videos.youtube_video_id')
            ->orderByDesc('l6_thumbnail_analyses.id')
            ->limit(60)
            ->get();

        // Comparaison : CTR reel (rapports reach) vs score technique simule.
        $rows = [];
        foreach ($analyses as $analysis) {
            $reach = ReachMetric::where('youtube_video_id', $analysis->youtube_video_id)
                ->orderByDesc('captured_on')->first();
            $rows[] = [
                'video_id' => $analysis->video_id,
                'title' => $analysis->title,
                'language' => $analysis->language,
                'contrast' => $analysis->metrics['contrast_rms'] ?? null,
                'ctr' => $reach?->thumbnail_impressions_ctr,
                'impressions' => $reach?->thumbnail_impressions,
                'score' => $analysis->score['value'] ?? null,
                'downscale' => $analysis->downscale_scores['320x180']['contrast_retention'] ?? null,
            ];
        }

        return view('l6.pages.thumbnails', ['rows' => $rows]);
    }
}
