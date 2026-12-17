<?php

namespace App\Jobs;

use App\Models\Recommendation;
use App\Models\SystemRun;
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
 * Evaluation des strategies APPLIQUEES : comparaison baseline vs productions
 * posterieures, conclusion confirmee/negative/inconclusive (jamais de
 * victoire decleree sur echantillon insuffisant).
 */
class EvaluateStrategies implements ShouldQueue, ShouldBeUnique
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
        return 'l6:strategy:eval';
    }

    public function handle(RecommendationService $service): void
    {
        $run = SystemRun::start('strategy_eval', null, 'scheduler');
        try {
            $applied = Recommendation::where('status', 'applied')
                ->whereNotNull('applied_at')
                ->where('applied_at', '<', now()->subDays(7))
                ->get();

            $evaluated = 0;
            $results = [];
            foreach ($applied as $recommendation) {
                if ($recommendation->evaluation !== null) {
                    continue;
                }
                $evaluation = $service->evaluate($recommendation);
                $evaluated++;
                $results[] = [
                    'id' => $recommendation->id,
                    'strategy' => $recommendation->strategy_key,
                    'language' => $recommendation->language,
                    'result' => $evaluation->result,
                ];
                Log::info('[L6] Evaluation strategie', end($results));
            }

            $run->markCompleted(['eligible' => $applied->count(), 'evaluated' => $evaluated, 'results' => $results]);
        } catch (Throwable $e) {
            $run->markFailed($e);
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        SystemRun::start('strategy_eval', null, 'scheduler', ['failed_final' => true])
            ->markFailed($e, ['final' => true]);
    }
}
