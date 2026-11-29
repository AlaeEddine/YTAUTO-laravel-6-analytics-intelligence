# L6 — Moteur d’amélioration continue (boucle fermée, gardée)

## 1. Boucle réellement implémentée

```
LearningEngine (statistiques déterministes, 90 j, FR/AR séparés)
  → l6_learning_observations
  → l6:recommendations:generate (draft, evidence, sample_size, confidence, version)
  → approbation humaine (UI / service)
  → l6:apply --approved-only  OU  job optionnel L6_AUTO_APPLY
  → recommandation `applied` + audit immuable dans l6_action_audits
  → GET /api/v1/strategies (pull par L2, lecture seule)
  → EvaluateStrategies (baseline vs après, ≥ 7 j)
  → l6:apply --rollback=ID si besoin
```

**`apply` ne publie rien.** Il ne fait que rendre une stratégie exportable via le
contrat JSON ; L6 n’écrit jamais dans L1–L5 et n’appelle aucun service L2/L3/L4.
L2 consomme ce contrat uniquement si `L2_L6_INTEGRATION_ENABLED=true` et reste
libre de ne jamais injecter de recommandation (`L2_L6_EDITORIAL_INJECTION_ENABLED=false`
par défaut). Le lecteur L6 reste accessible en shadow mode : le drapeau
`L6_ENABLED` ne bloque pas la lecture, seulement les effets de sortie.

## 2. Drapeaux (défaut conservateur)

| Variable | Défaut | Effet réel |
|---|---|---|
| `L6_ENABLED` | `false` | Autorise uniquement `apply`/`rollback`. Le `GET /api/v1/strategies` reste lisible en shadow mode ; les sync/analyses/learning ne sont pas coupés. |
| `L6_AUTO_APPLY` | `false` | Active le job quotidien `ApplyApprovedStrategies`. Avec `false`, le job est un **no-op**. |
| `L6_SHADOW_MODE_DAYS` | `14` | Âge minimal d’une recommandation approuvée avant auto-apply. |
| `L6_EXPORT_LIMIT` | `200` | Nombre maximal de stratégies par réponse du contrat. |
| `L6_WRITE_GUARD` | `block` | Refuse toute requête d’écriture visant une table hors `l6_*`. |

Avec `L6_AUTO_APPLY=false` (valeur livrée), L6 reste en **shadow mode** : il
observe, calcule et propose, sans modifier l’état d’une recommandation sans
action humaine explicite.

## 3. Commande `l6:apply`

```bat
php artisan l6:apply --approved-only --dry-run
php artisan l6:apply --approved-only --language=fr --actor=operateur
php artisan l6:apply --rollback=42 --actor=operateur
```

- `--approved-only` est **obligatoire** : sans lui, la commande échoue (aucune
  application implicite).
- `--dry-run` ne écrit rien.
- `--rollback=ID` retire une stratégie `applied` du contrat (`rolled_back`).
- Chaque transition crée une ligne `l6_action_audits` avec l’instantané exact
  du payload exporté, son hash SHA-256, l’acteur, l’état avant/après et le
  contrat de version.

## 4. Contrat L6 → L2

Endpoint : `GET /api/v1/strategies?language=fr&status=applied`

```json
{
  "contract": "ytautomation.l6.strategies/v1",
  "generated_at": "...",
  "count": 1,
  "strategies": [{
    "id": 42,
    "strategy": "hook_max_duration",
    "language": "fr",
    "scope": "scripts futurs",
    "recommendation": {"hook_max_duration": 7},
    "confidence": 0.82,
    "sample_size": 12,
    "status": "applied",
    "version": 1,
    "target_system": "L2",
    "contract_version": "ytautomation.l6.strategies/v1",
    "payload_hash": "sha256(...)",
    "evidence_summary": {"problem": "...", "observation": "...", "period": "..."}
  }]
}
```

- Seuls `approved` et `applied` sont exposables. `?status=draft` renvoie **422**
  : un appelant ne peut pas forcer la fuite d’un brouillon.
- Sans filtre `status`, les deux statuts autorisés sont retournés.
- L’ordre est déterministe (`language`, `strategy_key`, `version` décroissante).
- `id` + `payload_hash` permettent à L2 un cache idempotent.
- `payload_hash` couvre les 12 premières clés de l’item (pas `generated_at` ni
  lui-même). Après un `apply`, le hash exporté diffère du hash enregistré dans
  `l6_action_audits` avant la transition : les deux sont acceptés par le retour
  L2 → L6, sans changer le contrat JSON.
- Deux en-têtes HMAC additifs (`X-L6-Timestamp`, `X-L6-Signature`) sont présents
  si `L6_EXPORT_SECRET` est configuré ; le corps JSON reste inchangé.
- Le retour L2 → L6 utilise `POST /api/v1/strategies/feedback` (détails :
  `docs/L6_L2_INTEGRATION_CONTRACT_CHANGE.md`). Il est refusé par défaut
  (`L6_FEEDBACK_ENABLED=false`) et n’écrit que dans `l6_strategy_feedback` :
  il ne modifie jamais le statut d’une recommandation.
- Le consommateur L2 est branché explicitement (`L2_L6_INTEGRATION_ENABLED=false`
  par défaut) et n’injecte rien dans l’éditorial sans acceptation explicite et
  sans `L2_L6_EDITORIAL_INJECTION_ENABLED=true`.

## 5. Évaluation et honnêteté statistique

`EvaluateStrategies` ne traite que les recommandations `applied` depuis au moins
7 jours (une recommandation simplement `approved` n’est pas évaluée comme si
elle avait été appliquée). La métrique est `average_view_percentage`, avec
échantillons minimum configurés. Le résultat est `confirmed` / `negative` /
`inconclusive` — « données insuffisantes » reste un résultat valide, jamais un
échec masqué.

## 6. Périmètre et tests

- Seules des tables `l6_*` sont créées/écrites. La migration
  `2026_11_29_020000_create_l6_action_audits_table.php` respecte le préfixe.
- Les tests `tests/Feature/ContinuousImprovement*` utilisent une base SQLite
  `:memory:` : aucune connexion à `joboffers`, aucun test ne peut toucher L1–L5.
- `tests/Feature/ContinuousImprovementGuardsTest` vérifie les flags par défaut,
  le refus d’écriture hors `l6_*`, le statut de quota par connexion (`fr`/`ar`)
  et le refus de `l6:apply` implicite.
