# YTautomation L6 — Analytics Intelligence

Couche 6 : intelligence analytique YouTube (Analytics API + Reporting API),
apprentissage continu déterministe et recommandations versionnées — **sans
jamais écrire dans L1-L5** (export par contrat JSON).

## Installation (Windows / XAMPP / base partagée `joboffers`)

```bat
deploy\install-l6.bat
```
Puis : 2 projets Google Cloud Analytics (docs/OAUTH_SETUP.md),
`l6:oauth:authorize fr|ar`, vhost, tâches Windows
(`deploy\workers\install-l6-tasks.ps1`).

## Commandes essentielles

```bat
php artisan l6:doctor
php artisan l6:migrate
php artisan l6:oauth:authorize fr
php artisan l6:oauth:status
php artisan l6:analytics:sync
php artisan l6:analytics:backfill --days=30
php artisan l6:reporting:jobs
php artisan l6:reporting:sync
php artisan l6:retention:analyze
php artisan l6:thumbnails:analyze
php artisan l6:video:analyze
php artisan l6:mobile:analyze
php artisan l6:cta:analyze
php artisan l6:cohorts:build
php artisan l6:learning:run
php artisan l6:recommendations:generate
php artisan l6:apply --approved-only --dry-run
php artisan l6:apply --approved-only
php artisan l6:experiments:analyze
php artisan l6:report
php artisan l6:admin:user
php artisan test
```

## Documentation
docs/ : API_CAPABILITY_MATRIX, API_AUTHENTICATION, API_QUOTAS_AND_LIMITS,
API_INTEGRATION_DECISIONS, ARCHITECTURE_L6, CONTINUOUS_IMPROVEMENT,
DATABASE_SCHEMA, WINDOWS_DEPLOYMENT, QUEUE_OPERATIONS, OAUTH_SETUP,
PRODUCTION_CHECKLIST, RECOVERY_PROCEDURES.

## Règles appliquées par le code
1. Base unique `joboffers` ; tables `l6_*` ; garde d'écriture.
2. 2 projets Google Analytics NOUVEAUX (fr|ar), séparés des projets L4.
3. Mesures [measured] / calculs [calculated] / simulations [simulation] étiquetés.
4. Corrélation ≠ causalité ; « données insuffisantes » = résultat valide.
5. Recommandations versionnées, approbation humaine, `l6:apply --approved-only` audité, évaluation baseline/variant.
6. Boucle continue en shadow mode par défaut (`L6_ENABLED=false`, `L6_AUTO_APPLY=false`).
7. Export L2/L3 par contrat JSON versionné en lecture seule (`approved`/`applied` uniquement).
8. Aucun upload YouTube ; aucune écriture L1-L5 ; aucune donnée inventée.
