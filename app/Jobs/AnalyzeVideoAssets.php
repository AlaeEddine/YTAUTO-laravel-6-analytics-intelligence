<?php

namespace App\Jobs;

use App\Models\VideoRow;
use App\Services\Thumbnails\MobileQualityService;
use App\Services\Thumbnails\ThumbnailAnalysisService;
use App\Services\Video\VideoQualityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Analyse lourde (CPU) : miniatures + qualite video + scores mobiles.
 * File ISOLEE l6-cpu : ne bloque NI les synchronisations API NI L1-L5.
 */
class AnalyzeVideoAssets implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 600;

    public function __construct(public readonly ?int $videoId = null, public readonly int $limit = 10)
    {
    }

    public function handle(
        ThumbnailAnalysisService $thumbnails,
        VideoQualityService $quality,
        MobileQualityService $mobile,
    ): void {
        $query = VideoRow::query();
        if ($this->videoId !== null) {
            $query->where('id', $this->videoId);
        }

        $videos = $query->whereNotNull('youtube_video_id')
            ->orderByDesc('published_at')
            ->limit($this->limit)
            ->get();

        $analyzed = 0;
        foreach ($videos as $video) {
            $thumbnails->analyze($video);
            $quality->analyze($video);
            $mobile->readabilityScore($video);
            $analyzed++;
        }

        Log::info('[L6] Analyses d\'assets terminees', ['analyzed' => $analyzed]);
    }
}
