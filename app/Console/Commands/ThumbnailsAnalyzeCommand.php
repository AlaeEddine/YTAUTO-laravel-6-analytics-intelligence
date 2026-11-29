<?php

namespace App\Console\Commands;

use App\Jobs\AnalyzeVideoAssets;
use Illuminate\Console\Command;

class ThumbnailsAnalyzeCommand extends Command
{
    protected $signature = 'l6:thumbnails:analyze {--video=} {--limit=20}';

    protected $description = 'Analyse REELLE des miniatures (GD : contraste, densite, downscale simule, OCR optionnel)';

    public function handle(): int
    {
        AnalyzeVideoAssets::dispatchSync(
            $this->option('video') !== null ? (int) $this->option('video') : null,
            (int) $this->option('limit')
        );
        $this->info('Analyses de miniatures executees (scores SIMULATION, corrige au CTR reel si disponible).');
        return self::SUCCESS;
    }
}
