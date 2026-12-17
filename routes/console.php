<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduler L6 — autonomie reelle.
| Le scheduler declenche l'orchestrateur; l'orchestrateur dispatch les jobs
| idempotents selon echeances, connexions et cadence. Aucun declenchement IA
| requis pour le fonctionnement normal.
|--------------------------------------------------------------------------
*/

Schedule::job(new \App\Jobs\RunAutonomyOrchestrator('scheduler'))
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer()
    ->name('l6:autonomy:orchestrator');

// Sante des connexions Google (tokens, refresh).
Schedule::command('l6:oauth:status')
    ->everySixHours()
    ->withoutOverlapping()
    ->onOneServer();

// Rapport chiffre de synthese (journal).
Schedule::command('l6:report --days=30')
    ->dailyAt('23:40')
    ->withoutOverlapping()
    ->onOneServer();
