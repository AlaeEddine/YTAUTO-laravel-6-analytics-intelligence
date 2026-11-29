# API Authentication — YTautomation L6

## 1. Deux projets Google Cloud Analytics NOUVEAUX (règle §5)

| Usage | Langue | Projet | Statut |
|---|---|---|---|
| Analytics L6 | FR | `YOUTUBE_ANALYTICS_FR_*` (.env) | NOUVEAU, séparé du projet d'upload FR de L4 |
| Analytics L6 | AR | `YOUTUBE_ANALYTICS_AR_*` (.env) | NOUVEAU, séparé du projet d'upload AR de L4 |

Quatre projets distincts au total dans l'écosystème. **Jamais** de réutilisation
des credentials/tokens L4 ; jamais de consommation du quota des projets d'upload.

## 2. Procédure d'autorisation (par chaîne)

1. Créer le projet Google Cloud Console (Analytics FR ; Analytics AR) ;
   activer **YouTube Analytics API** + **YouTube Reporting API**.
2. Écran de consentement OAuth (mode **Production** recommandé — Testing
   expire les refresh tokens en 7 jours).
3. Créer un ID client OAuth « Application Web » avec l'URI de redirection :
   - FR : `http://l6.ytauto.local/google/fr/callback`
   - AR : `http://l6.ytauto.local/google/ar/callback`
   (HTTPS exigé en production : voir docs/WINDOWS_DEPLOYMENT.md §4.)
4. Renseigner `.env` (client id/secret/project id par chaîne).
5. `php artisan l6:oauth:authorize fr` (ou AR) → ouvrir l'URL → autoriser
   (compte propriétaire de la chaîne).
6. Retour automatique : tokens **chiffrés** dans `l6_channel_connections`,
   ID de chaîne repris de `l4_channels` (donnée métier réelle).

## 3. Durées / rafraîchissement documentés

- Access token ~1 h → refresh automatique avant chaque synchronisation.
- Refresh token : invalidé après 6 mois sans usage, par révocation, ou en
  projet Testing (7 j) → connexion marquée `expired`, **historique conservé**,
  bouton Réautoriser (jamais de suppression des données).

## 4. Scopes demandés (minimum documenté)

- `https://www.googleapis.com/auth/yt-analytics.readonly` — rapports
  d'activité et de portée non monétaires, jobs Reporting non monétaires.
- Le scope monétaire n'est **pas** demandé (aucune métrique de revenu).

## 5. Sécurité

- state anti-CSRF (40 car., cache 10 min, `hash_equals`).
- credentials + tokens chiffrés (Crypt AES-256-CBC) ; jamais journalisés
  bruts (expurgation) ; jamais affichés dans le dashboard.
- révocation propre (`oauth2.googleapis.com/revoke`) + purge locale.
