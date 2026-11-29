# OAuth L6 Redirect URI Fix — FINAL REPORT

**Date** : 2026-11-29  
**Projet** : `D:\YTautomation\laravel-6-analytics-intelligence` (L6 uniquement)  
**Statut global** : **PARTIAL** — correction locale Google-compatible appliquée et testée ; **consentement OAuth réel et vérification Google Cloud Console restent requis**.

## 1. Cause racine

L’erreur Google `400 invalid_request` / “doesn't comply with Google's OAuth 2.0 policy...” était causée par le callback généré sur un domaine non conforme :

- **Ancien `APP_URL`** : `http://l6.ytauto.local`
- **Anciens callbacks générés** : `http://l6.ytauto.local/google/fr/callback`, `http://l6.ytauto.local/google/ar/callback`

Pour un client OAuth **Web**, Google n’accepte pas un redirect URI HTTP sur un nom `.local`. Les redirect URIs HTTP loopback acceptés doivent être `localhost` / `127.0.0.1` / `::1` avec le port réel.

## 2. Audit routage local (lecture seule hors L6 .env)

| Élément | Constat |
|---|---|
| `APP_URL` L6 avant | `http://l6.ytauto.local` |
| Routes Laravel L6 | `GET /google/{channelCode}/callback` nommée `l6.google.callback` (`ConnectionsController@callback`) — OK FR/AR via paramètre |
| Apache écoute | `Listen 80`, `ServerName localhost:80`, vhosts inclus |
| VHost L6 | `*:80`, `ServerName l6.ytauto.local`, `DocumentRoot D:\YTautomation\laravel-6-analytics-intelligence` |
| Conflit localhost:80 | `ServerAlias localhost` déjà attribué au vhost L4 (`D:\YTautomation\laravel-4-youtube-uploader`). **Aucune modification vhost effectuée** pour ne pas impacter L4/autres projets. |
| VHost modifiés | **Aucun** |

## 3. Correction retenue (moins risquée)

Choix : **loopback IP explicite avec port réel dédié au test/consentement local**, sans toucher Apache/vhosts.

- **Nouveau `APP_URL` L6** : `http://127.0.0.1:8765`
- **Nouveau callback FR** : `http://127.0.0.1:8765/google/fr/callback`
- **Nouveau callback AR** : `http://127.0.0.1:8765/google/ar/callback`

Pourquoi ce choix :
- Conforme à la politique Google OAuth Web pour HTTP loopback.
- Ne modifie aucun vhost Apache existant, donc aucun impact sur L4/L5/autres projets XAMPP.
- Le port `8765` a été vérifié libre avant usage.

**Impact opérationnel** : pour compléter le consentement OAuth, L6 doit être servi sur `http://127.0.0.1:8765` (ex. `php artisan serve --host=127.0.0.1 --port=8765`). L’ancienne URL `http://l6.ytauto.local` peut rester utilisable via Apache pour le dashboard normal, mais l’OAuth Google doit utiliser l’APP_URL/callback loopback configuré. Pour un usage stable, envisager un alias/vhost dédié non conflictuel ou un reverse proxy HTTPS contrôlé — changement hors périmètre actuel.

## 4. Changements appliqués

| Fichier | Changement | Risque |
|---|---|---|
| `D:\YTautomation\laravel-6-analytics-intelligence\.env` | `APP_URL=http://l6.ytauto.local` → `APP_URL=http://127.0.0.1:8765` | Local uniquement ; affecte génération URL/callbacks L6. Aucun secret modifié. |

Aucun fichier L4 modifié. Aucun vhost Apache modifié. Aucun secret OAuth modifié. Aucun contrôle state/CSRF désactivé.

## 5. Vérifications de sécurité OAuth (code existant)

Contrôles confirmés dans le code L6 (Phase 4 déjà en place) :

- Scope demandé : `https://www.googleapis.com/auth/yt-analytics.readonly` uniquement.
- `state` anti-CSRF généré, stocké en cache, validé en callback ; rejet si invalide.
- `redirect_uri` construit par `GoogleOAuthClient::redirectUri()` depuis `APP_URL` + `/google/{channel}/callback` ; le **même redirect_uri** est utilisé pour l’autorisation et l’échange token (`handleCallback`).
- Vérification post-callback : scope readonly requis, identité chaîne attendue vérifiée par appel Analytics read-only `channel==expected`, 401/403 refusés.
- Tokens/secrets chiffrés en DB, champs hidden, pas exposés par logs/rapport.

## 6. Tests effectués

| Test | Résultat | Preuve |
|---|---|---|
| `php artisan config:clear` | OK | `config_clear.txt` |
| Résolution routes callback après config | `http://127.0.0.1:8765/google/fr/callback` et `/ar/callback` | `callback_routes_after.txt` |
| `redirect_uri` dans URL d’autorisation FR | Identique au callback FR | `check_redirect_param.php` output: `redirect_uri=http://127.0.0.1:8765/google/fr/callback` |
| `redirect_uri` dans URL d’autorisation AR | Identique au callback AR | `authorize_ar.txt` (redacted) |
| Accessibilité callback FR/AR | 302 vers `/connections` (comportement attendu sans code/state valides) | `test_callbacks.php` => `fr 302 .../connections`, `ar 302 .../connections` |
| Génération URLs OAuth FR/AR | OK, scope readonly, redirect_uri loopback | `authorize_fr.txt`, `authorize_ar.txt` (client_id/state redactés) |
| `php artisan l6:doctor` | Credentials OK FR/AR, connexions jamais autorisées | `doctor_after.txt` |
| Credentials L6 utilisés | FR projet `dreamjobyoutubefranalytics`, AR `dreamjobyoutubeanalytics` (déjà configurés Phase 4b) | doctor/config checks |
| Consentement OAuth réel | **NOT RUN** | Action manuelle utilisateur + Google Console |

## 7. Actions Google Cloud Console requises (obligatoires)

Enregistrer **exactement** ces URIs (caractère par caractère), dans les bons projets :

### Projet FR — `dreamjobyoutubefranalytics` (client OAuth Web L6 FR)
- URI de redirection autorisée : `http://127.0.0.1:8765/google/fr/callback`

### Projet AR — `dreamjobyoutubeanalytics` (client OAuth Web L6 AR)
- URI de redirection autorisée : `http://127.0.0.1:8765/google/ar/callback`

**Ne pas modifier les clients OAuth L4.**  
**Ne pas mettre l’URI FR dans le projet AR, ni l’inverse.**  
Si le port change, mettre à jour `APP_URL` L6, `config:clear`, et les URIs Console en conséquence.

## 8. Procédure de consentement réel (à exécuter manuellement)

1. Démarrer L6 sur le port loopback :
   ```powershell
   cd D:\YTautomation\laravel-6-analytics-intelligence
   php artisan serve --host=127.0.0.1 --port=8765
   ```
2. S’assurer que les URIs Console ci-dessus sont enregistrées.
3. Ouvrir dashboard L6 sur `http://127.0.0.1:8765` (login si requis).
4. **FR** : lancer `php artisan l6:oauth:authorize fr` ou bouton Connections, se connecter avec le compte propriétaire de `UCu2F8iqgw7X88WTyYD9XS9A`.
5. **AR** : lancer `php artisan l6:oauth:authorize ar`, compte propriétaire de `UCS4jXA8InSa-pSlkbhOXlfw`.
6. Vérifier :
   ```powershell
   php artisan l6:oauth:status
   php artisan l6:doctor
   ```
   Attendu : `connected`, bon projet, scope readonly, identité chaîne vérifiée, aucune erreur.
7. Seulement après : collecte read-only (`l6:analytics:sync`, puis reporting prudent). Ne pas lancer avant autorisation réelle.

## 9. Interdictions respectées

- Aucun fichier L4 modifié.
- Aucun vhost/autre projet XAMPP modifié.
- Aucun secret OAuth modifié/exposé.
- Aucune publication YouTube.
- Aucune migration production.
- Aucun CSRF/state désactivé.
- OAuth **non déclaré opérationnel** : consentement réel + vérification identité chaîne encore requis.