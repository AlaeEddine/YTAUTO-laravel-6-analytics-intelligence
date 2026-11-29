# PRODUCTION_CHECKLIST — L6

## Environnement
- [ ] PHP ≥ 8.2 (pdo_mysql, openssl, mbstring, gd, curl) ; ffprobe OPTIONNEL (détecté)
- [ ] `composer install --no-dev --optimize-autoloader`
- [ ] `.env` : DB `joboffers` identique aux couches existantes ; APP_KEY générée
- [ ] `APP_TIMEZONE=Africa/Casablanca`

## Base de données
- [ ] `l6:doctor` vert ; `l6:migrate` exécuté (tables `l6_*` uniquement)
- [ ] `SHOW TABLES LIKE 'l6_%'` conforme à docs/DATABASE_SCHEMA.md
- [ ] Aucune table L1-L5 modifiée ; garde d'écriture `block`

## Google Analytics ×2
- [ ] 2 projets NOUVEAUX créés (distincts des projets d'upload L4)
- [ ] YouTube Analytics API + Reporting API activées
- [ ] URIs callback déclarées ; scopes `yt-analytics.readonly`
- [ ] `l6:oauth:authorize fr` / `ar` effectués ; `l6:oauth:status` vert
- [ ] quotas suivis (l6_quota_usage) ; arrêt contrôlé vérifié

## Automatisation Windows
- [ ] vhost `l6.ytauto.local` (DocumentRoot public) + hosts + Apache
- [ ] `install-l6-tasks.ps1` : 3 tâches présentes et démarrées
- [ ] redémarrage Windows testé → reprise automatique

## Fonctionnement
- [ ] `l6:analytics:sync` : snapshots/retention/device par chaine
- [ ] `l6:reporting:jobs` : jobs reach créés uniquement si types disponibles
- [ ] `l6:reporting:sync` : CSV importés ; impressions/CTR dans l6_reach_metrics
- [ ] `l6:thumbnails:analyze` : analyses réelles (scores SIMULATION étiquetés)
- [ ] `l6:mobile:analyze` : part MOBILE [measured] ≠ score lisibilité [simulation]
- [ ] `l6:learning:run` : observations avec échantillons ; « données insuffisantes » possibles
- [ ] `l6:recommendations:generate` : draft → approbation manuelle
- [ ] contrat d'export `/api/v1/strategies` ne renvoie que les `approved`

## Honnêteté documentée
- [ ] aucune corrélation présentée comme causalité
- [ ] aucune mesure YouTube inventée ; absences déclarées
- [ ] `php artisan test` (statistiques pures) verts
