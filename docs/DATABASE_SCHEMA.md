# DATABASE_SCHEMA — L6 (base MySQL partagée `joboffers`)

> Base unique `joboffers` partagée L1-L5 ; L6 n'écrit QUE ses tables `l6_*`.

## Tables L6

| Table | Rôle | Notable |
|---|---|---|
| `l6_migrations` | repository isolé | config database.migrations.table |
| `l6_jobs` / `l6_failed_jobs` / `l6_job_batches` | queue dédiée | connexions `l6-database` + file `l6-cpu` |
| `l6_users` / `l6_password_reset_tokens` | authentification locale | `l6:admin:user` |
| `l6_channel_connections` | 2 connexions Google (fr/ar) | credentials+tokens CHIFFRÉS |
| `l6_videos` | univers vidéo | référence l4_uploads + features L1-L3 (JSON) |
| `l6_analytics_snapshots` | métriques par vidéo/jour | UNIQUE (video, jour) ; valeurs API |
| `l6_retention_points` | courbes de rétention | UNIQUE (video, jour, bucket 1..100) |
| `l6_device_metrics` | métriques par appareil | UNIQUE (video, chaine, jour, deviceType) |
| `l6_reporting_jobs` / `l6_reporting_reports` | jobs Reporting + CSV téléchargés | external ids ; is_backfill |
| `l6_reach_metrics` | impressions + CTR miniatures | UNIQUE (chaine, video, jour) ; source_report_id |
| `l6_thumbnail_analyses` | analyses miniatures | metrics + downscale (SIMULATION) + score facteurs |
| `l6_video_analyses` | technique + éditoriale | ffprobe optionnel ; éditorial L2 réel |
| `l6_video_scores` | scores versionnés | basis : measured/calculated/simulation |
| `l6_learning_observations` | observations déterministes | sample_size + confidence |
| `l6_recommendations` | recommandations versionnées | statut + évaluation JSON + version |
| `l6_recommendation_evaluations` | baseline vs variant | confirmed/negative/inconclusive |
| `l6_experiments` | A/B déclaratif | conclusion honnête |
| `l6_quota_usage` | quota par projet/jour | UNIQUE (chaine, api, jour) |
| `l6_state` / `l6_api_events` | curseurs + journal API | secrets expurgés |
| `l6_action_audits` | audit `apply`/`rollback`/auto-apply | payload + hash + acteur + états avant/après |

## Tables L1-L5 lues (SELECT uniquement)

`l4_uploads`, `l4_channels`, `l4_daily_selections`, `narration_jobs`,
`pipeline_runs`, `generated_scripts`, `job_offers` (+ vue
`job_offers_published`), `llm_providers`, et pour l'analyse CTA :
`l5_tracking_clicks` (clics réels L5). Aucune FK vers ces tables ; aucune
écriture (garde d'écriture active).

## Migrations

Fichiers : `database/migrations/l6/*.php` uniquement ; commande
**`l6:migrate`** (vérification statique : préfixe `l6_`, aucune opération
destructrice) ; INTERDIT : migrate:fresh/refresh/reset/db:wipe.
