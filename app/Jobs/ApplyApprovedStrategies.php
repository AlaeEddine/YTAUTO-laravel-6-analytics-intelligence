<?php

namespace App\Jobs;

use App\Services\Learning\RecommendationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Application automatique OPTIONNELLE de la boucle continue.
 * Sans L6_AUTO_APPLY=true, ce job est un no-op : aucune decision n'est
 * exportable, aucune ecriture n'est faite, meme si le scheduler le lance.
 */
class ApplyApprovedStrategies implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function handle(RecommendationService $service): void
    {
        $result = $service->autoApplyApproved('auto');
        if ($result['skipped']) {
            return; // etat shadow par defaut : rien a journaliser ni a modifier
        }

        Log::info('[L6] Application automatique guarded', [
            'eligible' => $result['eligible'],
            'applied' => $result['applied'],
            'ids' => $result['ids'],
            'note' => 'etat L6 applied uniquement ; aucun envoi direct vers L2/L3/L4',
        ]);
    }
}
