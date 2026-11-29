<?php

namespace App\Console\Commands;

use App\Jobs\SyncAnalytics;
use Illuminate\Console\Command;

/**
 * Backfill initial : fenetre J-{days}..J-1 (import idempotent par (video,jour)).
 * Ne cree ni doublon, ni requete inutile : les jours deja presents sont upsert.
 */
class AnalyticsBackfillCommand extends Command
{
    protected $signature = 'l6:analytics:backfill {--days=30 : fenetre de jours} {--channel=} ';

    protected $description = 'Rattrapage initial Analytics (fenetre J-{days}) : metriques/retention/appareils';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $channels = $this->option('channel') ? [strtolower((string) $this->option('channel'))] : ['fr', 'ar'];

        foreach ($channels as $channel) {
            $this->line("Backfill {$channel} sur {$days} jours...");
            SyncAnalytics::dispatchSync($channel, $days);
        }

        $this->info('Backfill termine (imports idempotents par (video, jour)).');
        return self::SUCCESS;
    }
}
