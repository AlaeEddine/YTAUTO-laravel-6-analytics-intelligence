# WINDOWS_DEPLOYMENT — L6 (XAMPP, aucun Docker)

## 1. Emplacements

| Élément | Valeur |
|---|---|
| Application | `D:\YTautomation\laravel-6-analytics-intelligence` |
| Base | MySQL partagé `joboffers` |
| URL locale | `http://l6.ytauto.local/` (DocumentRoot **public**) |
| Contrat d'export | `http://l6.ytauto.local/api/v1/strategies` |

## 2. Installation

```bat
deploy\install-l6.bat
```
composer install → .env → key:generate → l6:doctor → l6:migrate (tables l6_*)
→ utilisateur dashboard. Puis :

1. Créer les DEUX projets Google Cloud Analytics (FR, AR) — voir OAUTH_SETUP.md.
2. Vhost : intégrer `deploy\apache\httpd-l6.conf` (DocumentRoot public/).
3. `hosts` : `127.0.0.1 l6.ytauto.local` ; relancer Apache.
4. Tâches Windows : `powershell -ExecutionPolicy Bypass -File deploy\workers\install-l6-tasks.ps1`
   (crée 3 tâches : worker default, worker CPU, scheduler ; démarrage auto
   au logon/boot, relance automatique).

## 3. Processus permanents vs périodiques

| Type | Élément | Fréquence |
|---|---|---|
| Permanent | worker `l6-default` (sync API) | continu |
| Permanent | worker `l6-cpu` (analyses lourdes) | continu |
| Permanent | scheduler | 60 s |
| Périodique | l6:analytics:sync | horaire |
| Périodique | l6:reporting:sync | 30 min |
| Périodique | AnalyzeVideoAssets | 2 h |
| Périodique | l6:learning:run / :generate | 2×/jour |
| Périodique | EvaluateStrategies | quotidien 05:30 |

**Après redémarrage Windows : reprise automatique** (triggers AtLogOn +
AtStartup + RestartCount 5/1 min).

## 4. HTTPS (production)

L'API Google exige HTTPS pour les redirect URIs en production : servir
`l6.ytauto.local` via vhost HTTPS (mkcert) ou domaine réel ; recréer
l'ID client OAuth avec l'URI https correspondante.

## 5. Journalisation / arrêt

- logs : `storage/logs/l6.log`, `l6-worker-*.log`, `l6-scheduler.log`.
- arrêt propre : fichiers `storage\framework\l6-worker-*-*.stop` /
  `l6-scheduler.stop` (voir deploy/workers/stop-l6.bat).
