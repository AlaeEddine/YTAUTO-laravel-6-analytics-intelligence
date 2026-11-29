# API Quotas and Limits — YTautomation L6

| API | Limite documentée | Politique L6 |
|---|---|---|
| YouTube Analytics API | 1 requête = 1 unité ; chiffres non publiés (console GCP) | compteur `l6_quota_usage` par projet/jour ; plafond prudent configurable (`L6_DAILY_UNITS_PER_PROJECT=5000`) ; arrêt contrôlé à 85 % |
| YouTube Reporting API | « quota usage is not an issue » | jobs créés une fois ; CSV téléchargés une fois ; poll 30 min |
| Google OAuth | access ~1 h ; refresh 6 mois d'inutilisation | refresh programmé + détection expiration/révocation |
| Rétention | filtre `video==` UNE SEULE vidéo | une courbe par vidéo, re-collecte quotidienne fenêtrée |
| Top videos | maxResults ≤ 200 + sort obligatoire | respecté dans `topVideosReport` |
| Rapports reach | quotidiens, dispo 60 j (30 j historique), backfill = nouvel id | import idempotent par (chaine, video, jour) + remplacement backfill |

## Comptage interne

- `l6_quota_usage` : (channel_code, api, usage_date) → units_used.
- `QuotaGuard::consume()` avant chaque appel API ; exception = arrêt
  contrôlé de la synchronisation (données conservées, reprise au prochain
  cycle après reset minuit).
- Journal `l6_api_events` (scope analytics.fr|ar / reporting.* / oauth.*) —
  secrets expurgés.

## Fréquences d'interrogation (scheduler)

| Tâche | Fréquence | Justification |
|---|---|---|
| l6:analytics:sync | horaire | fenêtre stable J-3..J-1, requêtes ≈ 2/vidéo |
| l6:reporting:sync | 30 min | rapports quotidiens ; createdAfter incrémental |
| AnalyzeVideoAssets (queue l6-cpu) | 2 h | CPU isolé |
| l6:learning:run | 2×/jour | déterministe, lecture DB |
