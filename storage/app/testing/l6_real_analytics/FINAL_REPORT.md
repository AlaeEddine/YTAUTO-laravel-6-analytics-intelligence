# Phase 3 — Validation L6 sur données Analytics réelles

**Date** : 2026-11-29  
**Périmètre** : `laravel-6-analytics-intelligence` (L6), contrat L6 ↔ L2, sans écriture de production.  
**Dossier de preuves** : `storage/app/testing/l6_real_analytics/`

---

## 1. Conclusion exécutive

La collecte de métriques YouTube **réelles** n’a pas pu être exécutée : les six variables d’environnement des deux projets Google Analytics L6 sont présentes mais **vides** après analyse par le parseur Dotenv, et la table `l6_channel_connections` ne contient **aucune autorisation OAuth**. Le diagnostic `l6:doctor` confirme `CREDENTIALS MANQUANTS` pour `fr` et `ar`, et `l6:oauth:status` indique « jamais autorisée » pour les deux chaînes.

Utiliser les projets Google de L4 (FR/AR) aurait melangé les quotas et les identités de projet, ce qui est explicitement interdit. Aucun appel YouTube Analytics/Reporting authentifié n’a donc été effectué, aucune métrique réelle n’a été inventée, et **toutes les conclusions métier sont `données insuffisantes`**.

En revanche, l’audit, les corrections de persistance indispensables, les tests isolés et le test HTTP réel L6 ↔ L2 ont été menés à terme. Le contrat et l’infrastructure sont validés ; la donnée réelle manquante reste un blocage humain (configuration OAuth L6 dédiée).

---

## 2. Périmètre et garde-fous respectés

| Exigence | État |
|---|---|
| Projets Google L4 FR, L4 AR et L6 strictement séparés | ✅ clés distinctes : L4 `YOUTUBE_FR_*` / `YOUTUBE_AR_*`, L6 `YOUTUBE_ANALYTICS_FR_*` / `YOUTUBE_ANALYTICS_AR_*`; aucun quota croisé |
| Scope unique `https://www.googleapis.com/auth/yt-analytics.readonly` | ✅ configuré dans `config/ytauto.php:46`; aucun scope monétaire |
| Aucun secret OAuth affiché ni exporté | ✅ audit par noms de clés, longueurs et présence uniquement; aucune valeur imprimée |
| Aucune modification YouTube | ✅ aucun upload, publication, changement de titre/description/cadence |
| Aucun `L6_AUTO_APPLY` | ✅ `false` dans la base auditée et dans le harnais |
| Aucune migration sur base réelle | ✅ migrations seulement en `:memory:` et dans deux fichiers SQLite temporaires |
| Aucune modification L1/L3/L4/L5 | ✅ aucun fichier de ces dépôts modifié durant cette phase |
| Aucune modification L2 | ✅ aucun fichier L2 modifié durant cette phase (seules les modifications antérieures d’intégration demeurent) |
| Aucun commit / push / déploiement | ✅ vérifié en fin d’exécution |
| ZIP L4 inchangé | ✅ SHA-256 `2093509FB6C3466164637E98F0E422E295959293CB26FA1DE498C68087653A67` |

---

## 3. Audit des connexions, quotas et secrets

### 3.1 configuration et identité des projets

- L6 déclare deux projets indépendants, l’un pour `fr`, l’autre pour `ar`, avec `channel_code` respectif.
- Les clés L4 et L6 ne se recouvrent pas : aucun `YOUTUBE_FR_*` / `YOUTUBE_AR_*` dans L6, aucun `YOUTUBE_ANALYTICS_*` dans L4.
- Le diagnostic Dotenv (`dotenv_probe.txt`) indique une longueur de **0 caractère** pour les six clés L6 :

  - `YOUTUBE_ANALYTICS_FR_PROJECT_ID`
  - `YOUTUBE_ANALYTICS_FR_CLIENT_ID`
  - `YOUTUBE_ANALYTICS_FR_CLIENT_SECRET`
  - `YOUTUBE_ANALYTICS_AR_PROJECT_ID`
  - `YOUTUBE_ANALYTICS_AR_CLIENT_ID`
  - `YOUTUBE_ANALYTICS_AR_CLIENT_SECRET`

- `bootstrap/cache/config.php` absent : il ne s’agit donc pas d’un cache de configuration périmé.
- Chaînes L4 lues en lecture seule : `fr` → `UCu2F8iqgw7X88WTyYD9XS9A`, `ar` → `UCS4jXA8InSa-pSlkbhOXlfw`; 16 uploads publiés en FR et 15 en AR. Ces identifiants publics ne sont pas des secrets.
- `l6_channel_connections` : **0 ligne**. Aucun `google_project_id`, aucun `youtube_channel_id`, aucun token, aucune date d’autorisation.

### 3.2 tokens et refresh

- Les champs `client_id`, `client_secret`, `access_token`, `refresh_token` sont chiffrés via les accesseurs de `app/Models/ChannelConnection.php` et déclarés `hidden`.
- Le flux d’autorisation, le callback et le refresh existent dans `GoogleOAuthClient.php`.
- **Écart relevé** : aucune vérification explicite des scopes accordés avant l’appel API. À corriger lors de la configuration OAuth réelle, sans élargir le scope.

### 3.3 quotas, erreurs et retries

- `QuotaGuard` sépare les compteurs par `channel_code`, `api` et jour; aucun compteur partagé avec L4.
- Un défaut réel a été trouvé et corrigé : le cast `date` du modèle `QuotaUsage` écrivait `Y-m-d 00:00:00` dans une colonne `DATE`, rendant `updateOrCreate()` incapable de retrouver la ligne du jour et produisant une violation de contrainte `UNIQUE` dès le deuxième appel. Le cast a été supprimé et la lecture utilise `whereDate()`.
- Écarts documentés mais non corrigés dans cette phase (non indispensables à la preuve, et nécessiteraient une décision de contrat) : pas de boucle `nextPageToken` dans `YouTubeReportingClient`, pas de retry/backoff interne, `429_backoff_seconds` non utilisé, quota consommé avant l’appel HTTP, `dispatchSync()` contourne les retries de file.

### 3.4 surface HTTP et secrets

- Les routes `/api/v1/strategies` et `/api/v1/strategies/feedback` sont publiques **par contrat**, mais signées HMAC et ne contiennent aucun secret (vérifié par analyse du corps HTTP).
- Le dashboard L6 était annoncé « authentifié » dans les commentaires alors qu’aucune route `/login` n’existait. Une authentification locale minimale a été ajoutée : `AuthController`, routes `login`/`logout`, vue `auth.login`, middleware `auth:l6-web` sur le groupe dashboard, redirection des invités vers `l6.login`.
- Les routes `/api/v1/*` sont exemptées de CSRF (contrat machine-à-machine HMAC), sans exposer de session.

---

## 4. Métriques collectées / non collectées

### 4.1 YouTube Analytics v2

Le client demande 10 métriques par vidéo et par jour : `views`, `engagedViews`, `estimatedMinutesWatched`, `averageViewDuration`, `averageViewPercentage`, `likes`, `comments`, `shares`, `subscribersGained`, `subscribersLost`. La rétention demande `audienceWatchRatio` et `relativeRetentionPerformance`; les appareils demandent `views`, `engagedViews`, `estimatedMinutesWatched`.

**En production** : 0 réponse API, donc **0 mesure disponible**. Aucune valeur n’a été remplacée par zéro.

**En test isolé** (`RealAnalyticsPersistenceTest`) : seules `views` et `likes` étaient présentes dans la réponse simulée. Le test vérifie explicitement que `comments`, `shares` et `subscribers_gained` restent `NULL` et que la liste des métriques absentes est conservée dans `raw.metrics_unavailable`.

### 4.2 YouTube Reporting v1

- Impressions et CTR sont issus des rapports `channel_reach_*`, pas de l’API Analytics v2.
- **En production** : `l6_reporting_jobs = 0`, `l6_reporting_reports = 0`, `l6_reach_metrics = 0`. Donc impressions et CTR sont **indisponibles**, et non égaux à zéro.
- Le endpoint public de découverte `https://www.googleapis.com/discovery/v1/apis/youtubeAnalytics/v2/rest` a été consulté sans authentification pour confirmer la documentation; aucune donnée de compte n’a été lue.

### 4.3 Horodatage et fenêtres

- Les dates renvoyées par YouTube sont des dates calendaires. Le raw persisté enregistre désormais : source, chaîne, vidéo, en-têtes, ligne exacte, métriques disponibles/absentes, `observed_at`, `timezone` et `observation_window` (`start`/`end`).
- Fenêtre stable utilisée par le code : `J-(daysBack+1)` à `J-1`, `daysBack=3` par défaut; rétention sur 28 jours; appareils sur 8 jours.
- Le fuseau de l’application au moment de l’audit était `+01:00`. Aucune comparaison inter-jours n’a été faite sans fenêtre comparable.

---

## 5. Corrections de persistance indispensables

| Fichier | Correction | Raison |
|---|---|---|
| `app/Services/Analytics/SnapshotSyncService.php` | Persistance du payload brut, de la liste des métriques disponibles/absentes, de `observed_at`, du fuseau et de la fenêtre d’observation | Distinguer « absent » de « zéro », conserver l’historique et permettre la vérification des fenêtres |
| `app/Services/Analytics/SnapshotSyncService.php` | Garde « newest wins » : un rapport plus ancien rejoué ne remplace pas une mesure plus récente du même `(vidéo, jour)` | Éviter qu’un backfill tardif détruise une mesure récente |
| `app/Models/QuotaUsage.php`, `app/Services/Support/QuotaGuard.php` | Suppression du cast `date` et lecture `whereDate()` | Corriger le doublon de compteur de quota détecté par test |
| `config/database.php` | Connexion `sqlite_file` réservée aux tests isolés | Permettre les migrations et le harnais HTTP hors production |
| `bootstrap/app.php`, `routes/web.php`, `app/Http/Controllers/AuthController.php`, `resources/views/auth/login.blade.php` | Authentification locale du dashboard et exemption CSRF des routes API HMAC | Aucune route publique ne doit exposer les métriques ou les connexions |

Aucune migration de schéma supplémentaire n’a été nécessaire ; les 8 migrations L6 existantes ont été exécutées avec succès sur des bases isolées.

---

## 6. Analyses sur données réelles

Seuils configurés : `min_sample_videos = 8`, `min_sample_days = 14`, `min_confidence = 0.6`. Les comparaisons ne peuvent porter que sur des fenêtres comparables et des échantillons ≥ 8; aucun cas individuel ne permet de conclure.

| Axe demandé | Données réelles disponibles | Résultat |
|---|---|---|
| Catégorie | 0 vidéo mesurée | `données insuffisantes` |
| Secteur | Aucune colonne « secteur » dans le contrat L6 actuel | `données insuffisantes` |
| Langue (`fr` / `ar`) | 0 snapshot par langue | `données insuffisantes` |
| Chaîne | 2 chaînes L4 présentes, 0 connexion L6 autorisée | `données insuffisantes` |
| Structure de titre | 0 titre associé à une mesure | `données insuffisantes` |
| Durée | 0 mesure de durée de visionnage réelle | `données insuffisantes` |
| Hook | 0 point de rétention réel | `données insuffisantes` |
| Heure / créneau | 0 mesure liée à `published_at` | `données insuffisantes` |
| Évolution du CTR | 0 ligne de portée (impressions/CTR) | `données insuffisantes` |
| Rétention / durée moyenne de vue | 0 point de rétention, 0 snapshot | `données insuffisantes` |
| Évolution des abonnés | colonnes présentes, 0 valeur réelle | `données insuffisantes` |

Aucune corrélation n’a été calculée sur ces axes, donc aucune affirmation causale n’est possible. Les corrélations implémentées dans `LearningEngine` restent des hypothèses statistiques non confirmées en l’absence de données.

---

## 7. Validation du retour L6 → L2

- En production, `l6_recommendations = 0` et les tables `l2_l6_*` ne sont pas présentes dans la base L6 : **aucun lien réel de contenu généré n’existe à valider en production**.
- Le chemin de traçabilité L2 a été audité : `l2_l6_recommendation_usages` relate la recommandation au `pipeline_run_id` et au `generated_script_id`; les événements utilisent `generated_script:<id>` comme `content_id`. Il n’existe pas de table L2 stockant l’`youtube_video_id` publié : le lien jusqu’à la vidéo YouTube passe par L4.
- Dans le harnais HTTP isolé, une recommandation L6 approuvée a été liée à `generated_script:4242` via une table d’usage L2, puis le retour `applied` a été envoyé en HTTP réel à L6. L’accusé de réception contient `created`, `event_key`, `recommendation_id`, `l6_status` et `contract_version`.
- **L’état `applied` ne signifie pas « efficace ».** Aucune mesure post-application réelle n’existe. Résultat final : `données insuffisantes`.

---

## 8. Test HTTP réel L6 ↔ L2 (boucle locale)

Harnais : `http/run_http_scenarios.ps1`, serveur L6 réel sur `127.0.0.1:8098`, client L2 réel dans un second processus PHP, bases SQLite temporaires distinctes, **aucun `Http::fake()`**, aucun appel YouTube. Le serveur L6 tourne avec `L6_ENABLED=false` : le shadow mode n’a donc **pas** désactivé les vérifications HMAC.

| Scénario | Résultat HTTP observé | Conclusion |
|---|---|---|
| Export `GET /api/v1/strategies` | 200, contrat `ytautomation.l6.strategies/v1`, 1 recommandation | Lecture autorisée en shadow mode ✅ |
| Corps d’export sans secret | Aucune chaîne `client_secret`, `access_token`, `refresh_token`, `api_key`, `authorization` | ✅ |
| Dashboard `/connections` sans session | 302 vers `/login` plus aucune route publique de métriques | ✅ |
| Retour `applied` signé HMAC | 201, `created=true`, `event_key`, `l6_status=approved` | ✅ |
| Lien de contenu L2 | `content_id=generated_script:4242` dans la table d’usage et dans le journal L6 | ✅ |
| Rejeu strictement identique | 200, `created=false`, même `event_key`, 1 seule ligne en L6 | Idempotence ✅ |
| Statut métier L6 | Reste `approved` après retour L2 | `applied` n’écrit pas le statut ✅ |
| Signature absente | 401 | ✅ |
| Signature invalide | 401 | ✅ |
| Horodatage hors fenêtre (anti-rejeu) | 401 | ✅ |
| Version de contrat inconnue côté L6 | 422 | ✅ |
| Hash historique audité | 201 | Compatibilité contractuelle additive ✅ |
| Indisponibilité temporaire (port fermé) | Exception L2 « indisponible ou timeout » | ✅ |
| Timeout réel (serveur local dormant) | Exception L2 après ~1 s | ✅ |
| Version de contrat inconnue côté L2 | Exception L2 « contrat non reconnu » | ✅ |

**17 scénarios réussis / 0 échec.** Preuve : `http/http_scenarios_result.json` et `http/run_http_scenarios_final2.log`.

---

## 9. Tests et preuves

| Suite | Résultat |
|---|---|
| L6 `php artisan test` | **28 passés / 157 assertions** (dont 3 nouveaux tests de persistance réelle isolée) |
| L2 `vendor/bin/phpunit` | **59 tests / 214 assertions** |
| Migrations L6 sur `:memory:` | 8 migrations OK |
| Migrations L6 et L2 sur SQLite fichier temporaire | OK (voir `http/l6_migrate_isolated.txt`, `http/l2_migrate_isolated.txt`) |
| Scénarios HTTP réels L2 → L6 | **17 réussis / 0 échec** (`http/http_scenarios_result.json`) |
| SHA-256 ZIP L4 | `2093509FB6C3466164637E98F0E422E295959293CB26FA1DE498C68087653A67` (inchangé) |

Fichiers de preuves principaux : `BASELINE.txt`, `doctor.txt`, `db_audit_sanitized.json`, `dotenv_probe.txt`, `env_presence_safe.json`, `read_only_commands.txt`, `real_persistence_test.txt`, `l6_full_suite.txt`, `l2_full_suite.txt`, `http/http_scenarios_result.json`, `http/slow_router.php`, `audit_readonly.php`.

---

## 10. Écarts restants et actions humaines requises

1. **Blocage principal** : configurer les deux projets Google Cloud dédiés à L6 (FR et AR) dans `YOUTUBE_ANALYTICS_*`, puis autoriser OAuth avec le seul scope `yt-analytics.readonly`. Ne jamais réutiliser les projets L4.
2. Vérifier les scopes accordés avant le premier appel et conserver les tokens chiffrés dans `l6_channel_connections`.
3. Relancer la collecte sur la fenêtre stable, puis seulement ensuite calculer les analyses du §6 avec les seuils et fenêtres comparables.
4. Compléter les écarts documentés au §3.3 (pagination Reporting, retries/backoff, usage du raw, compteurs d’échecs) si une collecte réelle est relancée.
5. La validation humaine L4 des points #36–#39 reste absente et n’a pas été traitée dans cette phase.

**Aucune métrique réelle n’a été remplacée par une simulation. Aucune conclusion de performance n’est émise.**
