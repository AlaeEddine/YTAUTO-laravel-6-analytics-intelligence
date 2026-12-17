<?php

namespace App\Jobs;

use App\Models\SystemRun;
use App\Models\VideoRow;
use App\Services\Thumbnails\MobileQualityService;
use App\Services\Thumbnails\ThumbnailAnalysisService;
use App\Services\Video\VideoQualityService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Analyse lourde (CPU) : miniatures + qualite video + scores mobiles.
 * File ISOLEE l6-cpu : ne bloque NI les synchronisations API NI L1-L5.
 */
class AnalyzeVideoAssets implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 600;
    public int $uniqueFor = 3600;

    public function __construct(public readonly ?int $videoId = null, public readonly int $limit = 10)
    {
        $this->onQueue('l6-cpu');
    }

    public function uniqueId(): string
    {
        return 'l6:assets:'.($this->videoId ?? 'batch').':'.$this->limit;
    }

    public function handle(
        ThumbnailAnalysisService $thumbnails,
        VideoQualityService $quality,
        MobileQualityService $mobile,
    ): void {
        $run = SystemRun::start('asset_analysis', null, 'scheduler', [
            'video_id' => $this->videoId,
            'limit' => $this->limit,
        ]);

        try {
            $query = VideoRow::query()->whereNotNull('youtube_video_id');
            if ($this->videoId !== null) {
                $query->where('id', $this->videoId);
            } else {
                $query->where(function ($q) {
                    $q->whereDoesntHave('thumbnailAnalysis')
                        ->orWhereDoesntHave('videoAnalysis')
                        ->orWhereDoesntHave('mobileQuality');
                });
            }

            $videos = $query->orderByDesc('published_at')->limit($this->limit)->get();
            $analyzed = 0;
            foreach ($videos as $video) {
                $thumbnails->analyze($video);
                $quality->analyze($video);
                $mobile->readabilityScore($video);
                $analyzed++;
            }

            $meta = ['analyzed' => $analyzed, 'video_ids' => $videos->pluck('id')->all()];
            Log::info('[L6] Analyses d\'assets terminees', $meta);
            $run->markCompleted($meta);
        } catch (Throwable $e) {
            $run->markFailed($e);
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        SystemRun::start('asset_analysis', null, 'scheduler', ['failed_final' => true])
            ->markFailed($e, ['final' => true]);
    }
}
