# OAUTH_SETUP — L6 (deux projets Google Analytics)

## 1. Créer les DEUX nouveaux projets (règle §5 — jamais réutiliser L4)

1. https://console.cloud.google.com → NOUVEAU projet « yta-analytics-fr ».
2. APIs & Services → Activer : **YouTube Analytics API** + **YouTube Reporting API**.
3. Écran de consentement OAuth (externe ; mode **Production** — Testing
   expire les refresh tokens en 7 jours).
4. Credentials → ID OAuth « Application Web » :
   - URI de redirection : `http://l6.ytauto.local/google/fr/callback`
     (HTTPS en production : recréer l'ID client avec l'URI https).
5. Répéter pour « yta-analytics-ar » → `http://l6.ytauto.local/google/ar/callback`.

## 2. Renseigner .env

```env
YOUTUBE_ANALYTICS_FR_PROJECT_ID=...
YOUTUBE_ANALYTICS_FR_CLIENT_ID=...
YOUTUBE_ANALYTICS_FR_CLIENT_SECRET=...
YOUTUBE_ANALYTICS_AR_PROJECT_ID=...
YOUTUBE_ANALYTICS_AR_CLIENT_ID=...
YOUTUBE_ANALYTICS_AR_CLIENT_SECRET=...
```

## 3. Autoriser chaque chaîne

```bat
php artisan l6:oauth:authorize fr
:: ouvrir l'URL affichée, se connecter avec le compte propriétaire de la
:: chaîne FR, autoriser. Retour : http://l6.ytauto.local/google/fr/callback
php artisan l6:oauth:status
```

- Scope demandé : `https://www.googleapis.com/auth/yt-analytics.readonly`
  (lecture seule — le minimum documenté).
- access_type=offline + prompt=consent → refresh token conservé chiffré.
- L'ID de chaîne est lu dans `l4_channels` (donnée métier réelle).

## 4. Cycle de vie des tokens

| Événement | Comportement L6 |
|---|---|
| access ~1 h | refresh automatique avant chaque requête |
| refresh refusé (6 mois sans usage, révocation, Testing) | connexion `expired`, message dashboard, **historique conservé**, bouton Réautoriser |
| déconnexion opérateur | révocation propre Google + purge locale (chiffrée) |

## 5. Vérifications

- `php artisan l6:doctor` : credentials présents, connexions actives, quotas.
- Dashboard → Connexions Google : statut, dernière sync, quotas du jour.
