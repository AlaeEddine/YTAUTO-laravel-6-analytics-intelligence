# Configuration OAuth L4/L6 FR/AR — Rapport final

**Date** : 2026-11-29  
**Périmètre** : audit local read-only L4 + configuration L6 locale autorisée. Aucune modification fonctionnelle L4, aucune publication YouTube, aucune migration production, aucun `L6_AUTO_APPLY`, aucun commit/push/deploy.

## Résultat synthèse

| Élément | Statut | Détail |
|---|---|---|
| Fichier OAuth L4 AR | **PASS** | JSON valide, type `web`, `project_id/client_id/client_secret` présents. Correspond au mapping L4 AR configuré (comparaison hash_equals, sans exposer les valeurs). |
| Fichier OAuth L4 FR | **PASS** | JSON valide, type `web`, champs présents. Correspond au mapping L4 FR configuré. |
| Fichier OAuth L6 AR | **PASS** | JSON valide, type `web`, champs présents. Intégré dans `.env` L6 AR uniquement. |
| Fichier OAuth L6 FR | **PASS** | JSON valide, type `web`, champs présents. Intégré dans `.env` L6 FR uniquement. |
| L4 | **PASS (audit read-only)** | Config L4 résolue FR/AR; aucune modification L4. Différences de redirect URI Google Console notées (L4 AR JSON sans `:8000/`), mais aucun changement appliqué. |
| L6 FR | **PARTIAL** | Credentials configurés, `l6:doctor` les reconnaît, URL d’autorisation générée. **Connexion OAuth réelle non effectuée** (action manuelle requise). |
| L6 AR | **PARTIAL** | Credentials configurés, `l6:doctor` les reconnaît, URL d’autorisation générée. **Connexion OAuth réelle non effectuée**. |
| Secrets | **PASS** | Aucun secret imprimé dans les rapports/preuves. Audit par présence, longueurs, hash SHA-12 de project_id, préfixe numérique client_id, et comparaison hash_equals locale. |
| Tests | **PASS / PARTIAL** | `config:clear`, `l6:doctor`, `l6:oauth:status`, génération URL OAuth FR/AR OK. Collecte réelle non lancée avant autorisation utilisateur. |
| Prochaine action | **BLOCKED on human OAuth consent** | Autoriser FR puis AR dans navigateur avec les comptes propriétaires attendus; vérifier callback; puis lancer collecte read-only. |

## 1. Inventaire et intégrité des 4 fichiers

Preuve sanitizée : `oauth_files_audit_sanitized.json`.

| Fichier | Existe | JSON | Type | Champs requis | Redirect URIs déclarées (Google JSON) | Remarque |
|---|---:|---:|---|---|---|---|
| `dreamjobyoutube-client_secret_211246968173-...json` | Oui | Valide | `web` | OK | `http(s)://localhost`, `http(s)://127.0.0.1` (sans `:8000/`) | L4 AR existant. Mapping L4 AR correspond. Ne pas utiliser pour L6. |
| `dreamjobyoutubefr-client_secret_341254527846-...json` | Oui | Valide | `web` | OK | inclut `http(s)://127.0.0.1:8000/` et variantes localhost/127.0.0.1 | L4 FR existant. Mapping L4 FR correspond. |
| `dreamjobyoutubeanalytics-client_secret_330991256620-...json` | Oui | Valide | `web` | OK | inclut `http(s)://127.0.0.1:8000/` et variantes localhost/127.0.0.1 | L6 AR nouveau. Configuré dans L6 AR uniquement. |
| `dreamjobyoutubefranalytics-client_secret_792293518090-...json` | Oui | Valide | `web` | OK | inclut `http(s)://127.0.0.1:8000/` et variantes localhost/127.0.0.1 | L6 FR nouveau. Configuré dans L6 FR uniquement. |

Contrôles effectués : existence, `json_decode` valide, clé top-level `web`, présence `project_id/client_id/client_secret/auth_uri/token_uri/redirect_uris`, distinction FR/AR par préfixe numérique client_id + hash SHA-12 project_id (preuves non sensibles). Aucune inversion FR/AR détectée.

## 2. L4 — audit read-only (aucune modification)

Preuve : `l4_config_check.txt`, `compare_l4.php` (hash_equals local).

- `laravel-4-youtube-uploader/config/youtube.php` attend : `YOUTUBE_FR_GOOGLE_PROJECT/CLIENT_ID/CLIENT_SECRET` et `YOUTUBE_AR_*`, fallback legacy `YOUTUBE_CLIENT_ID/SECRET`. Redirect `YOUTUBE_REDIRECT_URI` défaut `http://127.0.0.1:8000/`.
- L4 `.env` contient les clés FR/AR avec valeurs non vides (longueurs vérifiées uniquement). La config résolue indique FR/AR = SET.
- Comparaison fichier JSON vs config L4 :
  - FR config == `dreamjobyoutubefr-client_secret_341254527846-...json` : **cid/sec/pid = match**.
  - AR config == `dreamjobyoutube-client_secret_211246968173-...json` : **cid/sec/pid = match**.
- Aucun fichier L4 modifié par cette mission ; aucune DB L4 touchée ; aucun refactor.

**Point d’attention L4 (non modifié)** : le JSON L4 AR déclare des redirect URIs localhost/127.0.0.1 sans `:8000/`, alors que la config L4 par défaut utilise `http://127.0.0.1:8000/`. Cela peut expliquer des problèmes OAuth locaux si la console Google n’a pas l’URI exacte. État **PARTIAL/à confirmer côté Google Console**, mais L4 reste gelé.

## 3. L6 — configuration des nouveaux credentials

Preuves : `l6_config_check.txt`, `compare_l6.php`, `l6_doctor.txt`, `l6_oauth_status.txt`.

- `.env` L6 mis à jour **uniquement** pour les 6 variables :
  - `YOUTUBE_ANALYTICS_FR_PROJECT_ID` = SET(26)
  - `YOUTUBE_ANALYTICS_FR_CLIENT_ID` = SET(72)
  - `YOUTUBE_ANALYTICS_FR_CLIENT_SECRET` = SET(35)
  - `YOUTUBE_ANALYTICS_AR_PROJECT_ID` = SET(24)
  - `YOUTUBE_ANALYTICS_AR_CLIENT_ID` = SET(72)
  - `YOUTUBE_ANALYTICS_AR_CLIENT_SECRET` = SET(35)
- Mapping vérifié par `hash_equals` :
  - FR env == `dreamjobyoutubefranalytics-client_secret_792293518090-...json` : **match**.
  - AR env == `dreamjobyoutubeanalytics-client_secret_330991256620-...json` : **match**.
- Aucun credential L4 utilisé dans L6.
- `.env` L6 n’a pas été remplacé ; autres paramètres conservés.
- `php artisan config:clear` exécuté.

## 4. Vérification Google OAuth / prérequis

| Contrôle | FR | AR | Statut |
|---|---|---|---|
| JSON client OAuth Web valide | Oui | Oui | **PASS** |
| Credentials L6 configurés dans `.env` | Oui | Oui | **PASS** |
| `l6:doctor` détecte credentials | Oui (`projet=dreamjobyoutubefranalytics`) | Oui (`projet=dreamjobyoutubeanalytics`) | **PASS** |
| Redirect URI callback L6 générée | `http://l6.ytauto.local/google/fr/callback` | `http://l6.ytauto.local/google/ar/callback` | **PASS côté app** |
| Redirect URI présente dans JSON Google | JSON contient variantes localhost/127.0.0.1 avec/sans `:8000/`; **ne contient pas explicitement `http://l6.ytauto.local/google/{fr,ar}/callback`** | idem | **BLOCKED/PARTIAL côté Google Console** |
| YouTube Analytics API activée | Non vérifiable localement sans appel API/console | Non vérifiable | **BLOCKED** |
| YouTube Reporting API activée | Non vérifiable localement | Non vérifiable | **BLOCKED** |
| YouTube Data API v3 requise | Le code L6 actuel n’en a pas besoin pour la vérification d’identité ajoutée (Analytics read-only) | idem | **PASS (non requis par code actuel)** |
| Scope readonly | `https://www.googleapis.com/auth/yt-analytics.readonly` | idem | **PASS** |

**Important** : `l6:oauth:authorize` génère des URLs avec `redirect_uri=http://l6.ytauto.local/google/{fr|ar}/callback`. Les JSON fournis ne listent pas cette URI. Il faut soit ajouter exactement cette URI dans chaque client OAuth Google Console, soit utiliser un APP_URL/URI locale déjà enregistrée et aligner la config/console. Sans alignement exact, Google renverra `redirect_uri_mismatch`.

## 5. Tests L6 exécutés

| Commande | Résultat | Statut |
|---|---|---|
| `php artisan config:clear` | Configuration cache cleared | **PASS** |
| `php artisan l6:doctor` | Credentials OK pour FR/AR; connexions `jamais autorisee`; aucune erreur credentials | **PASS** (config) / **PARTIAL** (OAuth non autorisé) |
| `php artisan l6:oauth:status` | FR/AR `jamais autorisee` | **PARTIAL** |
| `php artisan l6:oauth:authorize fr` | URL générée (preuve redacted) | **PASS** |
| `php artisan l6:oauth:authorize ar` | URL générée (preuve redacted) | **PASS** |
| Collecte réelle | Non lancée | **NOT RUN** (autorisation requise) |

## 6. Autorisation interactive (action humaine requise)

Ne pas simuler. Étapes exactes :

1. **Ajouter dans Google Cloud Console** (client FR Analytics, puis AR Analytics) l’URI de redirection exacte utilisée par L6, ou adapter L6/APP_URL à une URI déjà autorisée. URI attendue actuellement :
   - `http://l6.ytauto.local/google/fr/callback`
   - `http://l6.ytauto.local/google/ar/callback`
2. Vérifier que **YouTube Analytics API** et **YouTube Reporting API** sont activées dans chaque projet Analytics FR/AR.
3. Démarrer L6 sur l’URL correspondante (`APP_URL`), session authentifiée dashboard.
4. **FR** : ouvrir l’URL générée par `php artisan l6:oauth:authorize fr` ou bouton `/connections` ; se connecter avec le **compte propriétaire** de `UCu2F8iqgw7X88WTyYD9XS9A` ; accepter uniquement le scope readonly.
5. **AR** : idem avec `php artisan l6:oauth:authorize ar` et compte propriétaire de `UCS4jXA8InSa-pSlkbhOXlfw`.
6. Après chaque callback, vérifier `php artisan l6:oauth:status` = `connected`, bon `google_project_id`, pas d’erreur, identité chaîne vérifiée par L6.
7. Seulement après : lancer collecte read-only `php artisan l6:analytics:sync --channel=fr` puis `--channel=ar`, puis Reporting jobs/sync prudemment.

## 7. Sécurité

- Aucun secret exposé dans terminal rapporté, logs de preuve, ou rapport final.
- Fichiers JSON OAuth non déplacés/supprimés/commités. Root `.gitignore` renforcé avec `*client_secret*.apps.googleusercontent.com.json` (vérifié par `git check-ignore --no-index`).
- L4 inchangé. Aucune API YouTube en écriture. Aucun `L6_AUTO_APPLY`. Aucune migration production.

## 8. État Git / périmètre

- L4: modifications préexistantes non liées à cette mission ; aucun changement effectué par moi.
- L6: `.env` modifié localement (non commité) pour les 6 variables Analytics; code/tests précédents de Phase 4 présents; preuves ajoutées sous `storage/app/testing/oauth_credentials_configuration/`.
- Root: `.gitignore` mis à jour pour ignorer les JSON `client_secret*.apps.googleusercontent.com.json`; les deux anciens fichiers renommés apparaissent supprimés et les 4 nouveaux non trackés/ignorés.

## 9. Prochaine action

**Prochaine action = autorisation interactive OAuth FR puis AR** (humaine), après alignement des redirect URIs dans Google Console avec `APP_URL`/callbacks L6. La collecte Analytics réelle reste une étape ultérieure distincte.