# L6 — livraison de l'intégration vers L2 (contrat + retour)

**Date** : 2026-11-29  
**Périmètre** : L6 uniquement pour ce qui est écrit ici ; le consommateur L2 est décrit dans
`laravel-2-orchestrator/storage/app/testing/l6_l2_integration/FINAL_REPORT.md`.

---

## 1. Changements de contrat documentés avant implémentation

Document : `docs/L6_L2_INTEGRATION_CONTRACT_CHANGE.md`.

| Changement | Additif ? | Défaut | Effet |
|---|---|---|---|
| En-têtes HMAC `X-L6-Timestamp` / `X-L6-Signature` sur `GET /api/v1/strategies` | oui, corps JSON inchangé | secret vide → aucun en-tête | Détection de modification, fenêtre anti-rejeu |
| `POST /api/v1/strategies/feedback` | nouveau endpoint | `L6_FEEDBACK_ENABLED=false` → 403 | Journalise les événements L2, ne change jamais le statut L6 |
| Table `l6_strategy_feedback` | nouvelle table `l6_*` | — | Idempotence par clé SHA-256, historique des retours |
| `L6_FEEDBACK_REQUIRE_SIGNATURE`, `L6_FEEDBACK_SECRET`, `L6_FEEDBACK_MAX_BODY_KB` | nouveaux flags | `true` / vide / 128 | Refus 401 si HMAC invalide, 422 si corps invalide |

Aucun champ du GET v1 n'a été retiré, renommé ou réordonné. Aucune recommandation n'est appliquée
automatiquement du fait de ces changements.

## 2. Cohérence documentaire corrigée

- `L6_ENABLED` gate uniquement `apply`/`rollback`. Le `GET /api/v1/strategies` reste lisible en
  shadow mode (L2 doit pouvoir enregistrer sans appliquer). Corrigé dans
  `docs/CONTINUOUS_IMPROVEMENT.md`, `.env.example` et `config/ytauto.php`.
- Le hash d'audit précédant la transition `applied` diffère du hash exporté ensuite. Le
  validateur de feedback accepte le hash courant ou un hash historique de `l6_action_audits`.
  Aucun changement de contrat. Documenté dans `docs/CONTINUOUS_IMPROVEMENT.md`.
- La mention d'un ancien drapeau L2 dans la doc L6 a été remplacée par
  `L2_L6_INTEGRATION_ENABLED` / `L2_L6_EDITORIAL_INJECTION_ENABLED`.

## 3. Preuves

| Commande | Résultat |
|---|---|
| `php artisan test` (suite L6 complète) | **OK — 25 tests, 129 assertions** |
| `php artisan test --filter=StrategyFeedbackTest` | **OK — 5 tests, 42 assertions** |
| `php -l` (9 fichiers du contrat) | `LINT_BAD=0` |
| `php artisan l6:migrate --pretend` | Static OK, uniquement `l6_*`, aucune écriture |
| `route:list --name=l6.api.strategies` | GET et POST présents |
| `composer validate` | `./composer.json is valid` |

Preuves : `full_suite.txt`, `php_lint.txt`, `commands_and_validate.txt`, `git_status.txt`,
`scope_and_l4_hash.txt` dans ce dossier.

## 4. Périmètre et blocages

- Aucune écriture hors `l6_*` ; migration `l6_strategy_feedback` sur `joboffers` **non exécutée**.
- Aucun appel réseau réel, aucune publication, aucun commit/push/deploy.
- L1, L3, L5 propres ; L4 modifié uniquement par sa mission antérieure et non touché ici.
- ZIP L4 inchangé : SHA-256 `2093509FB6C3466164637E98F0E422E295959293CB26FA1DE498C68087653A67`.
- Validation humaine des réconciliations L4 #36–#39 toujours requise ; mesures A/B live non faites.
