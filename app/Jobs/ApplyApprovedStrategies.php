<?php

namespace App\Jobs;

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
 * Application automatique OPTIONNELLE de la boucle continue.
 * Sans L6_AUTO_APPLY=true, ce job est un no-op trace comme blocked/skipped.
 */
class ApplyApprovedStrategies implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;
    public int $timeout = 120;
    public int $uniqueFor = 1800;

    public function __construct()
    {
        $this->onQueue('l6-default');
    }

    public function uniqueId(): string
    {
        return 'l6:strategy:apply';
    }

    public function handle(RecommendationService $service): void
    {
        $run = SystemRun::start('strategy_apply', null, 'scheduler');
        try {
            $result = $service->autoApplyApproved('auto');
            if (($result['skipped'] ?? false) === true) {
                $run->markBlocked($result['reason'] ?? 'guarded', $result);
                Log::info('[L6] Auto-apply bloque/skip', $result);
                return;
            }

            Log::info('[L6] Application automatique guarded', $result);
            $run->markCompleted($result);
        } catch (Throwable $e) {
            $run->markFailed($e);
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        SystemRun::start('strategy_apply', null, 'scheduler', ['failed_final' => true])
            ->markFailed($e, ['final' => true]);
    }
}
