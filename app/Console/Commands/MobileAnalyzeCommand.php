<?php

namespace App\Console\Commands;

use App\Models\VideoRow;
use App\Services\Thumbnails\MobileQualityService;
use Illuminate\Console\Command;

class MobileAnalyzeCommand extends Command
{
    protected $signature = 'l6:mobile:analyze {--video=}';

    protected $description = 'Qualite mobile : performances MOBILE observees + score de lisibilite SIMULE (distincts)';

    public function handle(MobileQualityService $mobile): int
    {
        if (($videoId = $this->option('video')) !== null) {
            $video = VideoRow::findOrFail((int) $videoId);
            $perf = $mobile->videoMobilePerformance($video);
            $score = $mobile->readabilityScore($video);
            $this->line('Performances observees (measured) : '.json_encode($perf['mobile'], JSON_UNESCAPED_UNICODE));
            $this->line('Score lisibilite (simulation) : '.($score?->value ?? 'non calcule'));
            return self::SUCCESS;
        }

        foreach (['fr', 'ar'] as $code) {
            $perf = $mobile->mobilePerformance($code);
            $this->line(sprintf(
                'Chaine %s : part mobile=%s engagement mobile=%s (echantillon %d jours) [measured]',
                $code,
                $perf['mobile_views_share'] ?? 'n/a',
                $perf['mobile_engaged_ratio'] ?? 'n/a',
                $perf['sample_days']
            ));
        }

        $this->warn('Rappel : la part MOBILE observee ne mesure pas la taille des ecrans ; la simulation de lisibilite est un score SEPARARE.');
        return self::SUCCESS;
    }
}
