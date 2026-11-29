# Phase 4 — Connexion OAuth YouTube FR/AR et première collecte réelle

**Date** : 2026-11-29  
**Périmètre** : `D:\YTautomation\laravel-6-analytics-intelligence` (L6 uniquement)  
**Référence** : `storage/app/testing/l6_real_analytics/FINAL_REPORT.md`  
**Dossier de preuves** : `storage/app/testing/l6_oauth_real_collection/`

## Statuts

| Élément | Statut | Détail |
|---|---|---|
| Audit mécanisme OAuth existant | **PASS** | Code, routes, commandes, config, modèle, migration et docs audités. |
| Corrections Phase 3 présentes | **PASS** | Persistance raw/métriques disponibles-absentes/newest-wins, quota, auth dashboard, CSRF API HMAC confirmés. |
| Configuration credentials OAuth FR | **BLOCKED** | `YOUTUBE_ANALYTICS_FR_PROJECT_ID/CLIENT_ID/CLIENT_SECRET` présents dans `.env` mais vides (longueur 0). |
| Configuration credentials OAuth AR | **BLOCKED** | `YOUTUBE_ANALYTICS_AR_PROJECT_ID/CLIENT_ID/CLIENT_SECRET` présents dans `.env` mais vides (longueur 0). |
| Connexion OAuth réelle FR | **BLOCKED** | Aucun client OAuth configuré ; aucune autorisation interactive effectuée. |
| Connexion OAuth réelle AR | **BLOCKED** | Aucun client OAuth configuré ; aucune autorisation interactive effectuée. |
| Identité chaîne FR vérifiée sur compte réel | **BLOCKED** | Dépend d’une connexion OAuth réelle. Vérification de code ajoutée et testée en simulation. |
| Identité chaîne AR vérifiée sur compte réel | **BLOCKED** | Dépend d’une connexion OAuth réelle. Vérification de code ajoutée et testée en simulation. |
| Première collecte réelle FR | **BLOCKED** | Aucun token réel ; aucun appel YouTube authentifié effectué. |
| Première collecte réelle AR | **BLOCKED** | Aucun token réel ; aucun appel YouTube authentifié effectué. |
| Tests sécurité/séparation FR-AR (simulés) | **PASS** | 9 tests OAuth ajoutés, 46 assertions ; suite L6 complète 37 tests / 203 assertions. |
| `l6:doctor` sans erreur credentials | **BLOCKED** | Doctor signale toujours `CREDENTIALS MANQUANTS` pour FR et AR (attendu sans credentials). |
| Suite L6 complète | **PASS** | 37 passés / 203 assertions. |
| Suite L2 complète | **NOT RUN** | Aucun fichier L2 modifié dans cette phase ; contrat L6↔L2 non touché. |
| Modifications production / publication YouTube | **NOT RUN** | Interdites ; aucune effectuée. |

## 1. Audit du mécanisme OAuth existant

### Mécanisme actuel

- **Flow** : OAuth 2.0 web-server flow Google, documenté dans `app/Services/Google/GoogleOAuthClient.php`.
- **Autorisation** : `GET https://accounts.google.com/o/oauth2/v2/auth` avec `response_type=code`, `access_type=offline`, `prompt=consent`, `include_granted_scopes=true`, `state` anti-CSRF stocké en cache (`l6_oauth_state_{channel}`), et scope `https://www.googleapis.com/auth/yt-analytics.readonly`.
- **Callback** : route publique `GET /google/{channelCode}/callback` (`routes/web.php`), contrôleur `ConnectionsController@callback`, validation du `state`, échange `code -> tokens` via `POST https://oauth2.googleapis.com/token`.
- **Refresh** : `refresh()` et `validAccessToken()` dans `GoogleOAuthClient`. Échec de refresh => connexion marquée `expired`, erreur enregistrée, historique conservé, pas de suppression de données.
- **Révocation** : `POST https://oauth2.googleapis.com/revoke`, puis purge locale des tokens et statut `disabled`.
- **Stockage** : `l6_channel_connections` (migration `2026_11_29_000100_create_l6_channel_connections_table.php`). `client_id`, `client_secret`, `access_token`, `refresh_token` chiffrés via accesseurs/modèle ; champs `hidden`.
- **Séparation FR/AR** : deux entrées de config `ytauto.google_projects.fr` et `.ar`, deux jeux de variables d’environnement, `channel_code` distinct, `google_project_id` persisté, quotas séparés par `channel_code`.
- **Commandes** : `l6:oauth:authorize {fr|ar}`, `l6:oauth:status`, `l6:doctor`.
- **UI** : page `/connections` derrière `auth:l6-web`; boutons autoriser/réautoriser/déconnecter.
- **Collecte** : `l6:analytics:sync`/`SyncAnalytics`/`SnapshotSyncService` ne collectent que si `ChannelConnection` est `connected`; `SyncReporting` idem.

### Écarts trouvés avant correction

1. **Identité de chaîne non vérifiée après OAuth** : le callback prenait `youtube_channel_id` depuis `l4_channels` mais ne vérifiait pas que le compte Google autorisé avait effectivement accès Analytics à cette chaîne. Risque d’association incorrecte de compte/projet.
2. **Scopes accordés non validés** : le code enregistrait `scope` tel quel sans refuser l’absence du scope readonly requis.
3. **Tests OAuth absents** : aucun test unitaire/feature ne couvrait state, refresh, révocation, séparation FR/AR, identité, scopes.

### Corrections Phase 4 (minimales)

- `app/Services/Google/GoogleOAuthClient.php` :
  - refuse l’autorisation si `l4_channels.youtube_channel_id` est absent pour la chaîne demandée ;
  - normalise les scopes et refuse si `https://www.googleapis.com/auth/yt-analytics.readonly` n’est pas accordé ;
  - après échange de token, effectue une vérification **lecture seule** via `GET youtubeanalytics.googleapis.com/v2/reports` avec `ids=channel=={youtube_channel_id attendu}`, `metrics=views`, fenêtre courte, avant de considérer la connexion connectée ;
  - en cas de 401/403, marque la connexion en erreur avec message non sensible et refuse la connexion ;
  - logue les événements OAuth sans secret (`ApiEvent`).
- `tests/Feature/OAuthConnectionTest.php` : nouveaux tests simulés (Http::fake) couvrant URL/state, callback valide, séparation FR/AR, scope manquant, identité refusée 403, refresh succès/échec, révocation.

Aucune réécriture du flow complet ; aucun changement de contrat L2 ; aucune modification L1/L3/L4/L5.

## 2. Variables requises et état de configuration (sans valeurs secrètes)

| Variable | Présente dans `.env` | Longueur parsée | État |
|---|---:|---:|---|
| `YOUTUBE_ANALYTICS_FR_PROJECT_ID` | Oui | 0 | **BLOCKED** |
| `YOUTUBE_ANALYTICS_FR_CLIENT_ID` | Oui | 0 | **BLOCKED** |
| `YOUTUBE_ANALYTICS_FR_CLIENT_SECRET` | Oui | 0 | **BLOCKED** |
| `YOUTUBE_ANALYTICS_AR_PROJECT_ID` | Oui | 0 | **BLOCKED** |
| `YOUTUBE_ANALYTICS_AR_CLIENT_ID` | Oui | 0 | **BLOCKED** |
| `YOUTUBE_ANALYTICS_AR_CLIENT_SECRET` | Oui | 0 | **BLOCKED** |

Autres paramètres pertinents :

- `APP_URL` actuel : utilisé pour construire `redirect_uri` (`/google/{fr|ar}/callback`). En production, utiliser HTTPS et enregistrer l’URI exacte dans chaque projet Google.
- `L6_DAILY_UNITS_PER_PROJECT=5000` (plafond prudent configurable) ; arrêt contrôlé à 85% par `QuotaGuard`.
- `L6_ENABLED=false`, `L6_AUTO_APPLY=false` (confirmés par Phase 3 / config). Aucun apply/auto-apply.
- Scope configuré : `https://www.googleapis.com/auth/yt-analytics.readonly` (`config/ytauto.php`). Aucun scope publication/modification.

## 3. État OAuth FR

| Contrôle | Statut | Preuve / détail |
|---|---|---|
| Credentials présents | **BLOCKED** | Longueur 0 dans `.env`. |
| OAuth autorisé | **BLOCKED** | `l6_channel_connections` : aucune ligne FR connectée. |
| Token utilisable | **BLOCKED** | Aucun token. |
| Refresh token disponible | **BLOCKED** | Aucun token. |
| Scope readonly accordé | **BLOCKED** | Non vérifiable sans OAuth réel. Contrôle code ajouté. |
| Identité chaîne vérifiée | **BLOCKED** | Non vérifiable sans OAuth réel. Contrôle code ajouté. |
| Connexion persistée | **BLOCKED** | Aucune ligne. |
| `l6:doctor` sans erreur credentials | **BLOCKED** | `doctor_initial.txt` : `CREDENTIALS MANQUANTS (.env)` pour `google_fr`. |

## 4. État OAuth AR

| Contrôle | Statut | Preuve / détail |
|---|---|---|
| Credentials présents | **BLOCKED** | Longueur 0 dans `.env`. |
| OAuth autorisé | **BLOCKED** | Aucune ligne AR connectée. |
| Token utilisable | **BLOCKED** | Aucun token. |
| Refresh token disponible | **BLOCKED** | Aucun token. |
| Scope readonly accordé | **BLOCKED** | Non vérifiable sans OAuth réel. Contrôle code ajouté. |
| Identité chaîne vérifiée | **BLOCKED** | Non vérifiable sans OAuth réel. Contrôle code ajouté. |
| Connexion persistée | **BLOCKED** | Aucune ligne. |
| `l6:doctor` sans erreur credentials | **BLOCKED** | `doctor_initial.txt` : `CREDENTIALS MANQUANTS (.env)` pour `google_ar`. |

## 5. Identité vérifiée de chaque chaîne

| Chaîne | YouTube channel ID attendu (source `l4_channels`, lecture seule) | Vérification réelle compte OAuth | Statut |
|---|---|---|---|
| FR | `UCu2F8iqgw7X88WTyYD9XS9A` | Impossible sans OAuth réel | **BLOCKED** |
| AR | `UCS4jXA8InSa-pSlkbhOXlfw` | Impossible sans OAuth réel | **BLOCKED** |

**Garantie de code ajoutée** : le callback refuse si l’ID attendu est absent, refuse si scope readonly manquant, puis appelle Analytics avec `ids=channel=={ID attendu}`. Une réponse 401/403 marque la connexion en erreur et empêche la collecte. Ceci a été validé par tests simulés, pas par comptes Google réels.

## 6. Scopes effectivement accordés

| Chaîne | Scope attendu | Scope accordé réel | Statut |
|---|---|---|---|
| FR | `https://www.googleapis.com/auth/yt-analytics.readonly` | Non observable (pas d’OAuth réel) | **BLOCKED** |
| AR | `https://www.googleapis.com/auth/yt-analytics.readonly` | Non observable (pas d’OAuth réel) | **BLOCKED** |

Aucun scope de publication/suppression/modification demandé par le code.

## 7. Nombre de vidéos et de mesures réellement collectées

| Chaîne | Vidéos publiées connues (L4, lecture) | Connexion OAuth réelle | Mesures Analytics réelles collectées | Statut |
|---|---:|---|---:|---|
| FR | 16 | Non | 0 | **BLOCKED** |
| AR | 15 | Non | 0 | **BLOCKED** |

Aucune mesure réelle n’a été collectée. Les tests de persistance existants utilisent des fixtures HTTP fake et sont clairement marqués comme tests, pas production.

## 8. Périodes couvertes

| Chaîne | Période réelle collectée | Statut |
|---|---|---|
| FR | Aucune | **BLOCKED** |
| AR | Aucune | **BLOCKED** |

Fenêtre standard prévue par le code : `J-(daysBack+1)` à `J-1` (défaut `daysBack=3`), rétention 28 jours, appareils 8 jours. Aucun backfill réel lancé.

## 9. Métriques disponibles et absentes

Aucune réponse API réelle reçue. Par conséquent, toutes les métriques demandées sont **non observées** (pas « zéro ») :

| Métrique | FR | AR |
|---|---|---|
| `views` | non observée | non observée |
| `impressions` | non observée (Reporting non autorisé) | non observée |
| `impressionsClickThroughRate` | non observée | non observée |
| `averageViewDuration` | non observée | non observée |
| `averageViewPercentage` | non observée | non observée |
| `estimatedMinutesWatched` | non observée | non observée |
| `likes` | non observée | non observée |
| `comments` | non observée | non observée |
| `shares` | non observée | non observée |
| `subscribersGained` | non observée | non observée |
| `subscribersLost` | non observée | non observée |

## 10. Quotas consommés si mesurables

| Chaîne | Quota réel consommé | Statut |
|---|---|---|
| FR | 0 (aucun appel API réel) | **PASS** (mesuré localement) |
| AR | 0 (aucun appel API réel) | **PASS** (mesuré localement) |

`QuotaGuard` reste séparé par `channel_code` et `api` ; correction du doublon Phase 3 toujours en place.

## 11. Résultats des tests

| Test / commande | Résultat | Statut | Preuve |
|---|---|---|---|
| `php -l` fichiers Phase 4 modifiés | No syntax errors | **PASS** | Sortie console |
| `php artisan test --filter=OAuthConnectionTest` | 9 passés / 46 assertions | **PASS** | `oauth_connection_test.txt` |
| `php artisan test` (L6 complet) | 37 passés / 203 assertions | **PASS** | `l6_full_suite.txt` |
| `php artisan l6:doctor` | Échec attendu : credentials FR/AR manquants | **BLOCKED** | `doctor_initial.txt` |
| `php artisan l6:oauth:status` | FR/AR jamais autorisée | **BLOCKED** | `oauth_status_initial.txt`, `oauth_status_final.txt` |
| Suite complète L2 | Non exécutée (aucun changement L2) | **NOT RUN** | — |
| Tests OAuth unitaires refresh/revoke/scope/state/identity | Couverts en feature simulée | **PASS** | `OAuthConnectionTest.php` |
| Collecte réelle | Non exécutable sans OAuth réel | **BLOCKED** | — |
| Backfill réel/cohérence temporelle réelle | Non exécutable sans OAuth réel | **BLOCKED** | Logique existante/newest-wins déjà testée en simulation |
| Vérification exposition secrets logs/rapports | Aucun secret écrit dans les preuves ; audit par présence/longueur uniquement | **PASS** | Ce rapport + fichiers `l6_oauth_real_collection/` |

## 12. Incidents et corrections

| Incident | Impact | Correction | Statut |
|---|---|---|---|
| Callback n’imposait pas le scope readonly requis | Risque d’accepter une autorisation insuffisante ou inadaptée | Validation explicite du scope requis ; connexion marquée erreur si absent | **PASS** |
| Identité chaîne non vérifiée après OAuth | Risque d’associer un compte Google à la mauvaise chaîne | Vérification Analytics read-only sur `channel==youtube_channel_id attendu` ; 401/403 refusés | **PASS** |
| Test FR/AR initial échouait avec fakes séquentiels | Faux négatif test ; révélait sensibilité au setup | Test rendu déterministe avec fake callback basé sur le code | **PASS** |
| Credentials L6 absents/vide | Impossible d’établir OAuth réel | Aucune simulation ; étapes manuelles documentées | **BLOCKED** |

## 13. Limites restantes

- **Blocage principal** : credentials Google Analytics FR/AR absents (valeurs vides). Sans eux, aucune connexion OAuth réelle ni collecte réelle possible.
- La vérification d’identité actuelle utilise une requête Analytics read-only sur l’ID attendu. Elle prouve l’accès Analytics à cette chaîne, mais ne remplace pas une validation humaine du compte Google utilisé lors du consentement.
- Les APIs/quotas réels Google ne sont pas mesurés par une collecte réelle dans cette phase.
- Backfill réel, rapports Reporting reach réels, cohérence temporelle sur données réelles, et analyses métier restent non exécutés.
- `l6:doctor` retournera échec tant que les credentials ne seront pas renseignés.

## 14. État exact de la boucle L6 → L2

| Élément | Statut | Détail |
|---|---|---|
| Export L6 `GET /api/v1/strategies` | **PASS** (Phase 3) | Lisible, signé si secret configuré, shadow mode compatible. |
| Retour L2→L6 HMAC + idempotence | **PASS** (Phase 3) | 17/17 scénarios HTTP réels locaux réussis. |
| Auth dashboard L6 | **PASS** | `/connections` protégé par `auth:l6-web`. |
| Lien recommandation → contenu L2 | **PARTIAL** | Lien `generated_script:<id>` prouvé en test/harness ; pas de `youtube_video_id` natif côté L2. |
| Lien contenu L2 → vidéo YouTube publiée → métriques réelles | **BLOCKED** | Nécessite OAuth réel, collecte réelle, et corrélation avec uploads L4 publiés. |
| Résultat mesuré post-application | **BLOCKED** | Aucune recommandation réellement appliquée avec mesure postérieure disponible. |
| Conclusion d’efficacité | **BLOCKED** | `données insuffisantes` ; ne pas confondre `applied` avec efficace. |

## 15. Étapes manuelles requises (sans simulation)

1. **Créer/configurer deux projets Google Cloud distincts** (un FR, un AR), séparés de L4. Activer YouTube Analytics API et YouTube Reporting API selon le besoin de collecte.
2. **Configurer l’écran de consentement OAuth** en Production (éviter expiration Testing 7 jours) avec le compte propriétaire approprié.
3. **Créer des credentials OAuth “Application Web”** par projet. Enregistrer les redirect URIs exacts :
   - `APP_URL/google/fr/callback`
   - `APP_URL/google/ar/callback`
4. **Renseigner `.env` L6** (sans commiter) :
   - `YOUTUBE_ANALYTICS_FR_PROJECT_ID`, `YOUTUBE_ANALYTICS_FR_CLIENT_ID`, `YOUTUBE_ANALYTICS_FR_CLIENT_SECRET`
   - `YOUTUBE_ANALYTICS_AR_PROJECT_ID`, `YOUTUBE_ANALYTICS_AR_CLIENT_ID`, `YOUTUBE_ANALYTICS_AR_CLIENT_SECRET`
5. **Vérifier la config** : `php artisan config:clear` si nécessaire, puis `php artisan l6:doctor`.
6. **Autoriser FR** avec le compte propriétaire de la chaîne FR : `php artisan l6:oauth:authorize fr` ou bouton UI `/connections`. Confirmer que la chaîne autorisée est bien `UCu2F8iqgw7X88WTyYD9XS9A`.
7. **Autoriser AR** avec le compte propriétaire de la chaîne AR : `UCS4jXA8InSa-pSlkbhOXlfw`.
8. **Valider** : `php artisan l6:oauth:status` doit montrer `connected` pour les chaînes autorisées, scope readonly, projet attendu, pas d’erreur.
9. **Première collecte réelle (lecture seule)** :
   - `php artisan l6:analytics:sync --channel=fr`
   - `php artisan l6:analytics:sync --channel=ar`
   - créer les jobs Reporting si nécessaire : `php artisan l6:reporting:jobs --channel=fr|ar`
   - `php artisan l6:reporting:sync --channel=fr|ar`
10. **Contrôler quotas avant backfill** : ne pas lancer de backfill massif sans mesurer le coût. Utiliser `l6:analytics:backfill --days=...` prudemment.
11. **Vérifier la persistance** : `l6:report`, requêtes DB en lecture, et preuves dans un nouveau dossier de collecte réelle.

## 16. Commandes exécutées (preuves)

```text
php artisan l6:doctor
php artisan l6:oauth:status
php artisan test --filter=OAuthConnectionTest
php artisan test
php -l app/Services/Google/GoogleOAuthClient.php tests/Feature/OAuthConnectionTest.php app/Http/Controllers/ConnectionsController.php app/Console/Commands/DoctorCommand.php
Get-FileHash D:\YTautomation\laravel-4-youtube-uploader-release.zip -Algorithm SHA256
```

## 17. Conclusion

Phase 4 est **PARTIAL/BLOCKED** : le travail technique réalisable sans credentials a été effectué (audit, durcissement identité/scope, tests, preuves), mais **aucune connexion OAuth réelle ni collecte réelle** n’a été établie faute de credentials configurés. Aucun succès n’a été simulé. La prochaine action bloquante est humaine : renseigner les six variables `YOUTUBE_ANALYTICS_*`, puis effectuer l’autorisation OAuth FR/AR avec les bons comptes Google.