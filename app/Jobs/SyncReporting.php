<?php

namespace App\Jobs;

use App\Models\ChannelConnection;
use App\Services\Analytics\ReachImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Reporting API : jobs reach + telechargement/CSV/import idempotent.
 * Ne pas traiter une ABSENCE TEMPORAIRE de rapport comme une absence
 * definitive (1er rapport <= 24-48h ; jobs recrees seulement si absents).
 */
class SyncReporting implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 600;

    public function __construct(public readonly string $channelCode, public readonly bool $ensureJobs = true)
    {
    }

    public function handle(ReachImportService $reach): void
    {
        $connection = ChannelConnection::where('channel_code', $this->channelCode)->first();
        if (! $connection || ! $connection->isConnected()) {
            return;
        }

        if ($this->ensureJobs) {
            $created = $reach->ensureReportingJobs($connection);
            if ($created !== []) {
                Log::info('[L6] Reporting jobs crees', ['channel' => $this->channelCode, 'types' => $created]);
            }
        }

        try {
            $stats = $reach->syncReports($connection);
            Log::info('[L6] Sync Reporting terminee', ['channel' => $this->channelCode] + $stats);
        } catch (Throwable $e) {
            Log::warning('[L6] Sync Reporting reportee : '.$e->getMessage());
            throw $e;
        }
    }
}
