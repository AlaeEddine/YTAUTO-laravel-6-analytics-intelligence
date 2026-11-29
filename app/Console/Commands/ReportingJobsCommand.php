<?php

namespace App\Console\Commands;

use App\Models\ChannelConnection;
use App\Services\Analytics\ReachImportService;
use Illuminate\Console\Command;

class ReportingJobsCommand extends Command
{
    protected $signature = 'l6:reporting:jobs {--channel=}';

    protected $description = 'Cree les jobs Reporting reach documentes (apres verification des types disponibles)';

    public function handle(ReachImportService $reach): int
    {
        $channels = $this->option('channel') ? [strtolower((string) $this->option('channel'))] : ['fr', 'ar'];

        foreach ($channels as $code) {
            $connection = ChannelConnection::where('channel_code', $code)->first();
            if (! $connection || ! $connection->isConnected()) {
                $this->warn("Connexion {$code} inactive : autorisez d'abord (l6:oauth:authorize {$code}).");
                continue;
            }
            $created = $reach->ensureReportingJobs($connection);
            $this->line($code.' : '.($created === [] ? 'jobs deja existants ou types non disponibles' : 'cree : '.implode(',', $created)));
        }

        return self::SUCCESS;
    }
}
