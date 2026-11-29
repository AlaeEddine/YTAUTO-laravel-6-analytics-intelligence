<?php

namespace App\Console\Commands;

use App\Services\Learning\RecommendationService;
use Illuminate\Console\Command;

class RecommendationsGenerateCommand extends Command
{
    protected $signature = 'l6:recommendations:generate {--language= : fr|ar (defaut les deux)}';

    protected $description = 'Genere les recommandations draft depuis les observations (versionnees, evidence jointe)';

    public function handle(RecommendationService $service): int
    {
        $languages = $this->option('language') ? [strtolower((string) $this->option('language'))] : ['fr', 'ar'];
        foreach ($languages as $language) {
            $result = $service->generateFromObservations($language);
            $this->line($language.' : '.$result['created'].' recommandation(s) creee(s).');
        }
        return self::SUCCESS;
    }
}
