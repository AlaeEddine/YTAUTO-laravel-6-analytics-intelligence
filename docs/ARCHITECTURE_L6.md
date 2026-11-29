# Architecture L6 — Analytics Intelligence Engine

## Vue d'ensemble

```
L4 (l4_uploads/l4_channels, SELECT) ──> VideoUniverseService (univers l6_videos
        |                                  + corrélation L1/L2/L3 en features)
        v
 DEUX projets Google Cloud Analytics (fr|ar) — GoogleOAuthClient
        |
        v
 YouTubeAnalyticsClient ──> SnapshotSyncService ──> l6_analytics_snapshots
 (v2/reports)                (rétention, device)      l6_retention_points
                                                      l6_device_metrics
 YouTubeReportingClient ──> ReachImportService ───> l6_reporting_jobs/reports
 (v1 jobs+CSV, backfills)                         l6_reach_metrics
        |
        v  (queue l6-cpu isolée)
 ThumbnailAnalysisService (GD + OCR optionnel) ──> l6_thumbnail_analyses
 MobileQualityService (measured + simulation)   ──> l6_video_scores
 VideoQualityService (ffprobe optionnel + L2)  ──> l6_video_analyses
        |
        v
 LearningEngine (statistiques déterministes) ──> l6_learning_observations
 RecommendationService (versionnées)          ──> l6_recommendations
 EvaluateStrategies (baseline vs après)      ──> l6_recommendation_evaluations
        |
        v
 CONTRAT D'EXPORT JSON : GET /api/v1/strategies (pull lecteur pour L2)
```

La transition `approved -> applied` est auditee dans `l6_action_audits` via
`l6:apply --approved-only` (ou le job optionnel `L6_AUTO_APPLY`, désactivé par
défaut). Elle ne modifie aucune table L1-L5 et ne publie rien : L2 consomme le
contrat en `pull`. Détails : `docs/CONTINUOUS_IMPROVEMENT.md`.

## Couches

| Couche | Rôle |
|---|---|
| `Services/Google` | OAuth 2 projets, clients Analytics/Reporting (quota, backoff, journalisation) |
| `Services/Analytics` | sync fenêtrée idempotente, import reach/backfill, analyse rétention |
| `Services/Thumbnails` | analyse GD réelle + downscale SIMULÉ + score mobile |
| `Services/Video` | qualité technique (ffprobe optionnel) + éditoriale (L2 réelle) |
| `Services/Learning` | moteur statistique déterministe, recommandations versionnées, évaluation |
| `Services/Support` | QuotaGuard (circuit breaker), VideoUniverseService, SvgChart (graphiques serveur) |
| `app/Jobs` | sync analytics/reporting, analyses CPU isolées, learning, évaluation |
| `app/Console/Commands` | 19 commandes `l6:*` (§10.5) dont l6:doctor, l6:migrate sécurisée |

## Bases distinguées structurellement (§7.6/§7.12)

`measured` (API) / `calculated` (cohorts, corrélations) / `simulation`
(downscale) — étiqueté dans chaque table de score et dans le dashboard.

## Séparations obligatoires appliquées

- FR et AR : projets, quotas, synchronisations, cohortes et recommandations
  séparés (jamais de comparaison directe trans-langue).
- L6 n'écrit QUE l6_* (garde d'écriture) ; L1-L5 en SELECT.
- Workers API vs workers CPU : queues `l6-default` et `l6-cpu` distinctes.
