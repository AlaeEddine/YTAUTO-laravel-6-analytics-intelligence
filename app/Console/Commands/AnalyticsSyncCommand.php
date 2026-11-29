<?php

namespace App\Console\Commands;

use App\Jobs\SyncAnalytics;
use Illuminate\Console\Command;

class AnalyticsSyncCommand extends Command
{
    protected $signature = 'l6:analytics:sync {--channel= : fr|ar (defaut : les deux)}';

    protected $description = 'Synchronise les metriques ciblees Analytics API (vues, retention, appareils)';

    public function handle(): int
    {
        $channels = $this->channels();
        foreach ($channels as $channel) {
            SyncAnalytics::dispatchSync($channel);
        }
        $this->info('Synchronisation Analytics terminee ('.implode(', ', $channels).').');
        return self::SUCCESS;
    }

    private function channels(): array
    {
        $channel = strtolower((string) $this->option('channel'));
        return $channel !== '' && in_array($channel, ['fr', 'ar'], true) ? [$channel] : ['fr', 'ar'];
    }
}
