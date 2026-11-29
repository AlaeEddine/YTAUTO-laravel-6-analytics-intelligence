<?php

namespace App\Jobs;

use App\Models\ChannelConnection;
use App\Services\Analytics\SnapshotSyncService;
use Illuminate\Bus\Queueable;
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
class SyncAnalytics implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 300;

    public function __construct(public readonly string $channelCode, public readonly int $daysBack = 3)
    {
    }

    public function handle(SnapshotSyncService $sync): void
    {
        $connection = ChannelConnection::where('channel_code', $this->channelCode)->first();
        if (! $connection || ! $connection->isConnected()) {
            Log::warning('[L6] Sync annulee : connexion '.$this->channelCode.' non active.');
            return;
        }

        try {
            $stats = $sync->syncChannel($connection, $this->daysBack);
            Log::info('[L6] Sync Analytics terminee', ['channel' => $this->channelCode] + $stats);
        } catch (Throwable $e) {
            // Quota atteint / API indisponible : reessai borne par le backoff.
            Log::warning('[L6] Sync Analytics reportee ('.$this->channelCode.') : '.$e->getMessage());
            throw $e;
        }
    }
}
