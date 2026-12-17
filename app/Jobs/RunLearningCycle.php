<?php

namespace App\Jobs;

use App\Models\SystemRun;
use App\Services\Learning\LearningEngine;
use App\Services\Learning\RecommendationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Cycle d'apprentissage (§8.6) : collecte des observations deterministes
 * FR et AR SEPAREMENT, puis generation des recommandations draft.
 * Aucune etape fictive : une absence de donnees produit une observation
 * "donnees insuffisantes" (resultat valide, pas un echec).
 */
class RunLearningCycle implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 300;
    public int $uniqueFor = 1800;

    public function __construct()
    {
        $this->onQueue('l6-default');
    }

    public function uniqueId(): string
    {
        return 'l6:learning:cycle';
    }

    public function handle(LearningEngine $engine, RecommendationService $recommendations): void
    {
        $run = SystemRun::start('learning_cycle', null, 'scheduler');
        try {
            $all = [];
            foreach (['fr', 'ar'] as $language) {
                $result = $engine->runCycle($language);
                $generated = $recommendations->generateFromObservations($language);
                $all[$language] = $result + $generated;
                Log::info('[L6] Cycle d\'apprentissage', $result + $generated);
            }
            $run->markCompleted(['languages' => $all]);
        } catch (Throwable $e) {
            $run->markFailed($e);
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        SystemRun::start('learning_cycle', null, 'scheduler', ['failed_final' => true])
            ->markFailed($e, ['final' => true]);
    }
}
