<?php

namespace App\Jobs;

use App\Models\ChannelConnection;
use App\Models\SystemRun;
use App\Services\Analytics\ReachImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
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
class SyncReporting implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $backoff = 600;
    public int $timeout = 300;
    public int $uniqueFor = 1800;

    public function __construct(public readonly string $channelCode, public readonly bool $ensureJobs = true)
    {
        $this->onQueue('l6-default');
    }

    public function uniqueId(): string
    {
        return 'l6:reporting:' . $this->channelCode;
    }

    public function handle(ReachImportService $reach): void
    {
        $run = SystemRun::start('reporting_sync', $this->channelCode, 'scheduler', ['ensure_jobs' => $this->ensureJobs]);
        $connection = ChannelConnection::where('channel_code', $this->channelCode)->first();
        if (! $connection || ! $connection->isConnected()) {
            $msg = 'Connexion ' . $this->channelCode . ' non active.';
            Log::warning('[L6] Reporting : ' . $msg);
            $run->markBlocked($msg);
            return;
        }

        try {
            $created = [];
            if ($this->ensureJobs) {
                $created = $reach->ensureReportingJobs($connection);
                if ($created !== []) {
                    Log::info('[L6] Reporting jobs crees', ['channel' => $this->channelCode, 'types' => $created]);
                }
            }
            $stats = $reach->syncReports($connection);
            $stats['jobs_created'] = $created;
            Log::info('[L6] Sync Reporting terminee', ['channel' => $this->channelCode] + $stats);
            $run->markCompleted($stats);
        } catch (Throwable $e) {
            Log::warning('[L6] Sync Reporting reportee : ' . $e->getMessage());
            $run->markFailed($e);
            throw $e;
        }
    }

    public function failed(Throwable $e): void
    {
        SystemRun::start('reporting_sync', $this->channelCode, 'scheduler', ['failed_final' => true])
            ->markFailed($e, ['final' => true]);
    }
}
