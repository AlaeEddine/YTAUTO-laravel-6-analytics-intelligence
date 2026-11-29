<?php

namespace App\Console\Commands;

use App\Models\VideoRow;
use App\Services\Analytics\RetentionAnalysisService;
use Illuminate\Console\Command;

class RetentionAnalyzeCommand extends Command
{
    protected $signature = 'l6:retention:analyze {--video= : id l6_videos} {--limit=20}';

    protected $description = 'Analyse deterministe des courbes de retention (chutes, sections, correlation timeline L3)';

    public function handle(RetentionAnalysisService $service): int
    {
        $query = VideoRow::query();
        if (($videoId = $this->option('video')) !== null) {
            $query->where('id', (int) $videoId);
        }

        $videos = $query->whereHas('retentionPoints')->limit((int) $this->option('limit'))->get();
        foreach ($videos as $video) {
            $analysis = $service->analyze($video);
            $this->line(sprintf(
                'Video #%d [%s] : initial=%.2f final=%.2f mean=%.2f plus_grande_chute=bucket %d (-%.2f) %s',
                $video->id,
                $video->language,
                $analysis['initial_retention'] ?? 0,
                $analysis['final_retention'] ?? 0,
                $analysis['mean_ratio'] ?? 0,
                $analysis['biggest_drop']['bucket'] ?? 0,
                $analysis['biggest_drop']['delta'] ?? 0,
                isset($analysis['biggest_drop']['l3_section']) ? 'section L3 : '.$analysis['biggest_drop']['l3_section']['label'] : '(timeline L3 absente)'
            ));
            foreach ($analysis['warnings'] as $warning) {
                $this->warn('  '.$warning);
            }
        }

        if ($videos->isEmpty()) {
            $this->warn('Aucune courbe de retention stockee : lancez l6:analytics:sync.');
        }

        return self::SUCCESS;
    }
}
