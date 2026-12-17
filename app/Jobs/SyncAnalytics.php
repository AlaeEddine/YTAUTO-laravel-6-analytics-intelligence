<?php

namespace App\Jobs;

use App\Models\ChannelConnection;
use App\Models\SystemRun;
use App\Services\Analytics\SnapshotSyncService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Synchronisation Analytics (metriques ciblees, retention, appareils) pour
 * une chaine. Rejouable : imports idempotents par (video, jour).
 */
class SyncAnalytics implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 300;
    public int $timeout = 300;
    public int $uniqueFor = 900;

    public function __construct(public readonly string $channelCode, public readonly int $daysBack = 3)
    {
        $this->onQueue('l6-default');
    }

    public function uniqueId(): string
    {
        return 'l6:analytics:' . $this->channelCode;
    }

    public function handle(SnapshotSyncService $sync): void
    {
        $run = SystemRun::start('analytics_sync', $this->channelCode, 'scheduler', ['days_back' => $this->daysBack]);
        $connection = ChannelConnection::where('channel_code', $this->channelCode)->first();
        if (! $connection || ! $connection->isConnected()) {
            $msg = 'Connexion ' . $this->channelCode . ' non active.';
            Log::warning('[L6] Sync annulee : ' . $msg);
            $run->markBlocked($msg);
            return;
        }

        try {
            $stats = $sync->syncChannel($connection, $this->daysBack);
            Log::info('[L6] Sync Analytics terminee', ['channel' => $this->channelCode] + $stats);
            $run->markCompleted($stats);
        } catch (Throwable $e) {
            Log::warning('[L6] Sync Analytics reportee (' . $this->channelCode . ') : ' . $e->getMessage());
            $run->markFailed($e);
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        SystemRun::start('analytics_sync', $this->channelCode, 'scheduler', ['failed_final' => true])
            ->markFailed($e, ['final' => true]);
    }
}
