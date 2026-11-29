<?php

use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Scheduler L6 — synchronisations selon la disponibilite REELLE des APIs
| (Reporting : rapports quotidiens ; Analytics : fenetres stables).
| Aucune interrogation excessive : intervalles configurables.
|--------------------------------------------------------------------------
*/

// Frequences issues de la configuration (et non plus codees en dur) :
// 60 minutes => 0 * * * * ; 1..59 => toutes les N minutes ; multiples
// de 60 => toutes les H heures. Valeur invalide ramenee a 60 minutes.
$l6PollCron = static function (int $minutes): string {
    if ($minutes >= 60 && $minutes % 60 === 0) {
        $hours = max(1, min(23, intdiv($minutes, 60)));

        return "0 */{$hours} * * *";
    }

    $minutes = max(1, min(59, $minutes));

    return "*/{$minutes} * * * *";
};

// Synchronisation Analytics (metriques, retention, appareils).
Schedule::command('l6:analytics:sync')
    ->cron($l6PollCron((int) config('ytauto.sync.snapshot_interval_minutes', 60)))
    ->withoutOverlapping()
    ->onOneServer();

// Reporting API : jobs + rapports disponibles (poll configurable).
Schedule::command('l6:reporting:sync')
    ->cron($l6PollCron((int) config('ytauto.sync.reporting_poll_minutes', 60)))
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

// Application guarded UNIQUEMENT si L6_AUTO_APPLY=true (defaut false).
// Le job est sans effet des que le drapeau est absent : aucune ecriture
// L1-L5, aucune publication, aucun envoi direct vers L2.
Schedule::job(new \App\Jobs\ApplyApprovedStrategies())->dailyAt('09:00');

// Evaluation des strategies appliquees (baseline vs productions).
Schedule::job(new \App\Jobs\EvaluateStrategies())->dailyAt('05:30');

// Sante des connexions Google (tokens, refresh).
Schedule::command('l6:oauth:status')->everySixHours();

// Rapport chiffre de synthese (journal).
Schedule::command('l6:report --days=30')->dailyAt('23:40');
