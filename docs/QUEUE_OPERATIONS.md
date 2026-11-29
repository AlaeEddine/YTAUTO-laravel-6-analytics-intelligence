# QUEUE_OPERATIONS — L6

## Isolation

| Élément | Valeur |
|---|---|
| Connexion | `l6-database` — tables `l6_jobs`, `l6_failed_jobs`, `l6_job_batches` |
| File API | `l6-default` (synchronisations Analytics/Reporting) |
| File CPU | `l6-cpu` (analyses images/vidéos — isolées, timeout 900 s) |

## Jobs et retries

| Job | File | tries | Nature |
|---|---|---|---|
| SyncAnalytics | l6-default | 3 / backoff 300 s | idempotent (upsert par (video, jour)) |
| SyncReporting | l6-default | 3 / backoff 600 s | idempotent (rapport par id ; backfill géré) |
| AnalyzeVideoAssets | l6-cpu | 2 / timeout 600 s | upsert des analyses |
| RunLearningCycle | l6-default | 2 | déterministe |
| EvaluateStrategies | l6-default | 2 | lecture seule |

## Opérations

```bat
php artisan tinker --execute="print_r(DB::table('l6_jobs')->select('queue',DB::raw('count(*) n'))->groupBy('queue')->get());"
php artisan queue:failed          :: l6_failed_jobs
php artisan queue:retry all
php artisan queue:restart
```

Workers Windows : `deploy\workers\l6-worker.ps1` (paramètre -Queue
l6-default|l6-cpu), supervision continue, verrous par file, signaux
stop/restart par fichier, journalisation dédiée par worker.
