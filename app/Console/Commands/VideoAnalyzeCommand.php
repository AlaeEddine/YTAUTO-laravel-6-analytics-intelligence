<?php

namespace App\Console\Commands;

use App\Models\VideoRow;
use App\Services\Video\VideoQualityService;
use Illuminate\Console\Command;

class VideoAnalyzeCommand extends Command
{
    protected $signature = 'l6:video:analyze {--video=} {--limit=20}';

    protected $description = 'Analyse qualite video : technique (ffprobe optionnel) + editoriale (L2 reel)';

    public function handle(VideoQualityService $service): int
    {
        $query = VideoRow::query();
        if (($videoId = $this->option('video')) !== null) {
            $query->where('id', (int) $videoId);
        }
        $videos = $query->orderByDesc('published_at')->limit((int) $this->option('limit'))->get();

        foreach ($videos as $video) {
            $analysis = $service->analyze($video);
            $this->line(sprintf(
                'Video #%d : technique=%s editoriale=%s',
                $video->id,
                ($analysis?->technical['available'] ?? false) ? 'ffprobe OK' : 'indisponible (declare)',
                ($analysis?->editorial['available'] ?? false) ? 'caracteristiques L2 OK' : 'absentes'
            ));
        }

        return self::SUCCESS;
    }
}
