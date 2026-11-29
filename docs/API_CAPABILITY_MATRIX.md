# API Capability Matrix — YTautomation L6 (audit documentaire)

> Audit 28-29/11/2026, documentations officielles Google uniquement (référence
> L5 pour les plateformes sociales). Règle : aucune fonctionnalité non
> documentée n'est présentée comme disponible.

## YouTube Analytics API v2 — IMPLÉMENTÉE

| Élément | Valeur documentée | Source |
|---|---|---|
| Endpoint | `GET https://youtubeanalytics.googleapis.com/v2/reports` (aucun body) | developers.google.com/youtube/analytics/reference/reports/query |
| Paramètres | `ids=channel=={CHANNEL_ID}` (ou `channel==MINE`), startDate/endDate, metrics, dimensions, filters (`video==VIDEO_ID`, jusqu'à 500 IDs sauf rétention), sort, maxResults | reports/query |
| Métriques cibles | views, engagedViews, estimatedMinutesWatched, averageViewDuration, averageViewPercentage, likes, comments, shares, subscribersGained, subscribersLost | /metrics + channel_reports |
| Rétention | dimensions=`elapsedVideoTimeRatio` (100 points/vidéo confirmés), metrics audienceWatchRatio/relativeRetentionPerformance/startedWatching/stoppedWatching/totalSegmentImpressions, filtre `video==` **UN SEUL ID** | dimensions + channel_reports |
| Appareils | deviceType : DESKTOP, GAME_CONSOLE, MOBILE, TABLET, TV, AUTOMOTIVE, WEARABLE, UNKNOWN_PLATFORM — metrics : views, engagedViews, estimatedMinutesWatched | dimensions + channel_reports |
| Top videos | maxResults ≤ 200, **sort obligatoire** | channel_reports |
| Auth | OAuth 2.0 ; scope `yt-analytics.readonly` (monétaire : `-monetary`) ; bandeau doc : reports.query requiert aussi youtube.readonly | reports/query, guides/authorization |
| Quota | **1 requête = 1 unité** ; limites visibles console GCP (non publiées) | data_model « Quota usage » |
| Erreurs | 400 « The query is not supported » (combinaison invalide) ; 403 métriques monétaires hors YPP | channel_reports |

## YouTube Reporting API v1 — IMPLÉMENTÉE (portée miniatures)

| Élément | Valeur documentée | Source |
|---|---|---|
| Base | `https://youtubereporting.googleapis.com/v1` | /reporting/v1/reference/rest |
| reportTypes.list | `GET /v1/reportTypes` (types **réellement disponibles**, vérifiés avant création) | reference/rest/v1/reportTypes/list |
| jobs.create / list | `POST /v1/jobs` (409 si déjà existant) / `GET /v1/jobs` | jobs/create, jobs/list |
| jobs.reports.list | `GET /v1/jobs/{id}/reports` (createdAfter, startTimeAtOrAfter…) | jobs.reports/list |
| Téléchargement | `GET {downloadUrl}` + en-tête Authorization (+ gzip) | jobs.reports + /v1/reports |
| Rapports reach | **`channel_reach_basic_a1`** (date, channel_id, video_id ; video_thumbnail_impressions, video_thumbnail_impressions_ctr) et **`channel_reach_combined_a1`** (+ traffic_source_type, traffic_source_detail, operating_system, device_type) | channel_reports + full_report_list |
| Périodicité | quotidien (24 h PST) ; 1er rapport ≤ 24-48 h après création du job | /v1/reports |
| Disponibilité | fichiers 60 jours (historique 30 j) ; **backfill = NOUVEL id, mêmes startTime/endTime** → n'importer que le createTime le plus récent | /v1/reports |
| Auth | `yt-analytics.readonly` suffit (non monétaire) ; chaîne/content owner authentifié obligatoire | guides/authorization |
| Quota | « not an issue » (donnée téléchargée une fois) | page d'intro |

## Google OAuth 2.0 web-server — IMPLÉMENTÉ (2 projets FR/AR)

| Élément | Valeur | Source |
|---|---|---|
| Authorization | `https://accounts.google.com/o/oauth2/v2/auth` (HTTPS ; access_type=offline, prompt=consent, state) | identity/protocols/oauth2/web-server |
| Token | `POST https://oauth2.googleapis.com/token` (authorization_code / refresh_token) | idem |
| Révocation | `POST https://oauth2.googleapis.com/revoke` | idem |
| PKCE | non documenté pour le web-server flow (native uniquement) | web-server + native-app |
| Durées | access ~1 h (expires_in) ; refresh invalidé après 6 mois d'inutilisation / révocation / projet en mode Testing (7 j) ; 100 tokens max/compte/client | identity/protocols/oauth2#expiration |

## NON VÉRIFIÉ (déclaré tel quel dans l'application)

1. Chiffres de quota Analytics (par projet/minute) : non publiés → compteur interne + circuit breaker prudent (5000 unités/jour/projet, configurable).
2. `alt=media`/media.download en REST pur : page de référence 404 — téléchargement documenté par GET direct du `downloadUrl`.
3. Incohérences internes de la doc Google (24 h vs 48 h de disponibilité) : valeur prudente retenue (48 h).
4. Sources détaillées : voir L5/docs/API_CAPABILITY_MATRIX.md (annexe) pour Facebook/Instagram/TikTok/LinkedIn.
