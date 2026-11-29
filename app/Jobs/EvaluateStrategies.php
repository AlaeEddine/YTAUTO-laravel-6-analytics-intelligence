<?php

namespace App\Jobs;

use App\Models\Recommendation;
use App\Services\Learning\RecommendationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Evaluation des strategies APPLIQUEES : comparaison baseline vs productions
 * posterieures, conclusion confirmee/negative/inconclusive (jamais de
 * victoire decleree sur echantillon insuffisant).
 */
class EvaluateStrategies implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function handle(RecommendationService $service): void
    {
        $applied = Recommendation::whereIn('status', ['applied', 'approved'])
            ->where('approved_at', '<', now()->subDays(7)) // periode d'observation minimale
            ->get();

        foreach ($applied as $recommendation) {
            $evaluation = $service->evaluate($recommendation);
            Log::info('[L6] Evaluation strategie', [
                'strategy' => $recommendation->strategy_key,
                'language' => $recommendation->language,
                'result' => $evaluation->result,
            ]);
        }
    }
}
