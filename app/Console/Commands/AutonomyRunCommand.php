<?php

namespace App\Console\Commands;

use App\Jobs\RunAutonomyOrchestrator;
use App\Services\Autonomy\AutonomyOrchestrator;
use Illuminate\Console\Command;

class AutonomyRunCommand extends Command
{
    protected $signature = 'l6:autonomy:run {--sync : Run orchestrator in-process for validation}';
    protected $description = 'Dispatch (or run sync) the L6 autonomous orchestrator.';

    public function handle(AutonomyOrchestrator $orchestrator): int
    {
        if ($this->option('sync')) {
            $result = $orchestrator->run('command');
            $this->line(json_encode($result, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
            return $result['status'] === 'failed' ? self::FAILURE : self::SUCCESS;
        }

        RunAutonomyOrchestrator::dispatch('command')->onQueue('l6-default');
        $this->info('Orchestrator dispatched to l6-default.');
        return self::SUCCESS;
    }
}
