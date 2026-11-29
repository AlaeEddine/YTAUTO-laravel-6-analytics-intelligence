# RECOVERY_PROCEDURES — L6

## INTERDICTIONS ABSOLUES
migrate:fresh / migrate:refresh / db:wipe / migrate:reset /
DROP|TRUNCATE — jamais. Corrections = migrations ADDITIVES `l6_*` via `l6:migrate`.

## Pannes types

### 1. Migration échouée
Lire l'erreur → nouvelle migration additive → relancer `l6:migrate` →
vérifier `SELECT * FROM l6_migrations`.

### 2. Token Google expiré/révoqué
Connexion marquée `expired` ; **aucune donnée historique supprimée** ;
action : dashboard → Réautoriser (l6:oauth:authorize {fr|ar}).

### 3. Quota atteint
Arrêt contrôlé de la synchronisation (exception contrôlée) ; reprise au
cycle suivant après reset quotidien ; ajuster `L6_DAILY_UNITS_PER_PROJECT`.

### 4. Rapport Reporting absent
Ne JAMAIS conclure « absence de données » : disponibilité 24-48 h documentée ;
le poll suivant re-essaie (createdAfter incrémental).

### 5. Backfill YouTube (correction)
Automatique : nouveau rapport = nouvel id → ré-import de la période, le
createTime le plus récent gagne (historique des corrections conservé).

### 6. Worker crash
`install-l6-tasks.ps1` relance automatiquement (RestartCount 5) ; jobs
restants dans `l6_jobs` / `l6_failed_jobs` → `queue:retry all` après
correction de la cause.

### 7. Base inaccessible
`l6:doctor` ; toujours repointer vers `joboffers` (jamais de base parallèle).

### 8. Perte APP_KEY
Tokens chiffrés illisibles → connexions en `expired` (réautorisation) ;
mesures, analyses et recommandations conservées (données non chiffrées).

### 9. Changement de schéma L4
`l6:doctor` signale les colonnes manquantes ; adapter config/ytauto.php
(read_contract) — jamais le cœur ; historique conservé.

### 10. Doubles workers
Verrous `storage\framework\l6-worker-{queue}.lock` (2 min) : un worker par
file uniquement.
