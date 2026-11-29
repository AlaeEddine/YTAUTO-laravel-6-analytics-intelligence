<?php

namespace App\Console\Commands;

use App\Jobs\EvaluateStrategies;
use App\Models\Experiment;
use Illuminate\Console\Command;

class ExperimentsAnalyzeCommand extends Command
{
    protected $signature = 'l6:experiments:analyze';

    protected $description = 'Analyse les experiences : baseline vs variante, confiance, conclusion honnete';

    public function handle(): int
    {
        EvaluateStrategies::dispatchSync();

        $experiments = Experiment::all();
        if ($experiments->isEmpty()) {
            $this->info('Aucune experience declaree : creation via le dashboard (Experiment Center).');
            return self::SUCCESS;
        }

        $this->table(
            ['#', 'Nom', 'Langue', 'Hypothese (extrait)', 'Echantillon min', 'Conclusion'],
            $experiments->map(fn ($e) => [
                $e->id, $e->name, $e->language,
                \Illuminate\Support\Str::limit($e->hypothesis, 40),
                (string) $e->min_sample,
                $e->conclusion,
            ])->all()
        );

        return self::SUCCESS;
    }
}
