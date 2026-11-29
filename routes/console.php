<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduler L6 — synchronisations selon la disponibilite REELLE des APIs
| (Reporting : rapports quotidiens ; Analytics : fenetres stables).
| Aucune interrogation excessive : intervalles configurables.
|--------------------------------------------------------------------------
*/

// Synchronisation Analytics (metriques, retention, appareils) : horaire.
Schedule::command('l6:analytics:sync')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

// Reporting API : jobs + rapports disponibles (poll configurable).
Schedule::command('l6:reporting:sync')
    ->everyThirtyMinutes()
    ->withoutOverlapping()
    ->onOneServer();

// Analyses lourdes CPU (miniatures, qualite) : file l6-cpu isolee.
Schedule::job((new \App\Jobs\AnalyzeVideoAssets(null, 10))->onQueue('l6-cpu'))
    ->everyTwoHours()
    ->withoutOverlapping();

// Cycle d'apprentissage deterministe : 2 fois par jour.
Schedule::command('l6:learning:run')->twiceDaily(7, 19);

// Generation des recommandations draft (apres apprentissage).
Schedule::command('l6:recommendations:generate')->twiceDaily(8, 20);

// Evaluation des strategies appliquees (baseline vs productions).
Schedule::job(new \App\Jobs\EvaluateStrategies())->dailyAt('05:30');

// Sante des connexions Google (tokens, refresh).
Schedule::command('l6:oauth:status')->everySixHours();

// Rapport chiffre de synthese (journal).
Schedule::command('l6:report --days=30')->dailyAt('23:40');
