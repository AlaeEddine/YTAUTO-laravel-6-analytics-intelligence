<?php

namespace App\Jobs;

use App\Services\Learning\LearningEngine;
use App\Services\Learning\RecommendationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Cycle d'apprentissage (§8.6) : collecte des observations deterministes
 * FR et AR SEPAREMENT, puis generation des recommandations draft.
 * Aucune etape fictive : une absence de donnees produit une observation
 * "donnees insuffisantes" (resultat valide, pas un echec).
 */
class RunLearningCycle implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function handle(LearningEngine $engine, RecommendationService $recommendations): void
    {
        foreach (['fr', 'ar'] as $language) {
            $result = $engine->runCycle($language);
            $generated = $recommendations->generateFromObservations($language);
            Log::info('[L6] Cycle d\'apprentissage', $result + $generated);
        }
    }
}
