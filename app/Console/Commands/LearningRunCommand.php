<?php

namespace App\Console\Commands;

use App\Jobs\RunLearningCycle;
use Illuminate\Console\Command;

class LearningRunCommand extends Command
{
    protected $signature = 'l6:learning:run';

    protected $description = 'Cycle d\'apprentissage : observations deterministes FR/AR (statistiques reelles)';

    public function handle(): int
    {
        RunLearningCycle::dispatchSync();
        $this->info('Cycle d\'apprentissage execute (calculs deterministes ; conclusions "donnees insuffisantes" possibles).');
        return self::SUCCESS;
    }
}
