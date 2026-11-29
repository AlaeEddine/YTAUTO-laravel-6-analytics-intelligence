<?php

namespace App\Console\Commands;

use App\Jobs\SyncReporting;
use Illuminate\Console\Command;

class ReportingSyncCommand extends Command
{
    protected $signature = 'l6:reporting:sync {--channel=} {--no-jobs : ne creer aucun job}';

    protected $description = 'Telecharge/importe les rapports Reporting disponibles (CSV, idempotent, backfills gere)';

    public function handle(): int
    {
        $channels = $this->option('channel') ? [strtolower((string) $this->option('channel'))] : ['fr', 'ar'];
        foreach ($channels as $channel) {
            SyncReporting::dispatchSync($channel, ! $this->option('no-jobs'));
        }
        $this->info('Synchronisation Reporting terminee.');
        return self::SUCCESS;
    }
}
