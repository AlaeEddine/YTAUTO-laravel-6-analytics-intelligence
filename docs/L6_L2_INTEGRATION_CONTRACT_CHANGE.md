# Changements de contrat L6 requis pour l’intégration L6 → L2

Ce document est écrit **avant** toute modification de code. Il décrit les seuls
changements nécessaires à l’intégration demandée et leurs conséquences. Aucun
changement ne modifie le sens des recommandations ni n’écrase une approbation
humaine.

## 1. État constaté

- `GET /api/v1/strategies` est public au niveau applicatif (aucun middleware
  `auth`, token, signature ou throttling dans L6), mais le vhost de déploiement
  le limite au local. Le payload est `contract`, `generated_at`, `count`,
  `strategies`.
- Chaque item contient `id`, `strategy`, `language`, `scope`, `recommendation`,
  `confidence`, `sample_size`, `status`, `version`, `target_system`,
  `contract_version`, `evidence_summary`, `payload_hash`.
- `payload_hash` couvre les 12 premières clés (avant ajout de `payload_hash`
  lui-même). Il ne couvre pas `generated_at`.
- L6 ne sait rien de ce que L2 fait d’une recommandation : aucune table ni
  endpoint de retour. Le rapport L6 qualifiait explicitement ce point de
  `BLOCKED` / non branché.
- Le budget de validité d’une recommandation n’est pas dans le contrat : seul
  `generated_at` existe. La durée de validité doit donc être une **politique
  consommateur** côté L2, pas un champ inventé côté L6.

## 2. Changement A — signature optionnelle du GET (additif)

**Nécessaire pour satisfaire le test « signature ou intégrité invalide » sans
casser les consommateurs existants.**

- L6 ajoute deux en-têtes **uniquement si** `L6_EXPORT_SECRET` est renseigné :
  - `X-L6-Timestamp` : epoch ISO-8601 ;
  - `X-L6-Signature` : `sha256=<hex>` avec
    `HMAC_SHA256(secret, timestamp . "." . corps_brut_json)`.
- Le corps JSON et toutes les clés existantes restent **strictement inchangés**.
- Aucun secret n’est journalisé. Aucun token n’est stocké dans la base.
- Conséquence : un consommateur qui ne configure pas le secret continue de
  recevoir la même réponse non signée ; un consommateur qui le configure peut
  rejeter une réponse modifiée, replayée hors fenêtre ou signée avec une autre
  clé. La fenêtre anti-rejeu est configurable (`L6_EXPORT_SIGNATURE_TTL`,
  défaut 300 s).

## 3. Changement B — endpoint de retour L2 → L6 (nouveau)

**Nécessaire pour que L6 puisse connaître réception, acceptation, refus,
application et contenu généré.**

- Route additive : `POST /api/v1/strategies/feedback`.
-表 unique : `l6_strategy_feedback` (préfixe `l6_`, migration dédiée validée
  par `l6:migrate`). Elle stocke : `recommendation_id`, `strategy_key`,
  `language`, `contract_version`, `payload_hash`, `event`, `l2_content_id`,
  `l2_content_type`, `payload`, `event_payload`, `l2_occurred_at`,
  `received_at`, `source`, `actor`, `event_key`.
- Événements autorisés : `received`, `accepted`, `rejected`, `applied`,
  `rollback`. `l2_content_id` est obligatoire pour `applied` et interdit pour
  les autres (sauf `rollback`, où il peut identifier le contenu concerné).
- Idempotence : `event_key = sha256(contract|recommendation_id|payload_hash|
  event|l2_content_id|l2_occurred_at)`, contrainte UNIQUE. Un doublon renvoie
  `200` avec le même `event_key`, sans seconde ligne.
- Validation : version de contrat, existence de la recommandation L6, hash
  correspondant soit au payload exportable courant, soit à un hash déjà audité
  pour cette recommandation (cas du rollback), horodatage ISO-8601, taille
  bornée.
- Le retour **ne modifie jamais** `l6_recommendations.status` et n’appelle
  aucun service L1–L5. Il n’écrit que dans `l6_*`.

### Flags (défauts conservateurs)

| Variable | Défaut | Effet |
|---|---|---|
| `L6_FEEDBACK_ENABLED` | `false` | Active le endpoint de retour. |
| `L6_FEEDBACK_REQUIRE_SIGNATURE` | `true` | Exige HMAC sur le corps de retour. |
| `L6_FEEDBACK_SECRET` | vide | Secret partagé avec L2 (peut être le même que `L6_EXPORT_SECRET`, mais configuration séparée). |
| `L6_FEEDBACK_MAX_BODY_KB` | `128` | Limite de taille du corps JSON. |

Avec `L6_FEEDBACK_ENABLED=false`, le endpoint répond `403` : aucun retour n’est
accepté par défaut. Les tests L2 simulent le endpoint et les tests L6 activent
le flag uniquement dans une base SQLite `:memory:`.

## 4. Changement C — cohérence documentaire (sans changement de comportement)

- La doc affirme que `L6_ENABLED` garde l’export, alors que le code laisse
  l’export lisible en shadow. **Décision retenue : aucun changement de code** :
  L2 doit pouvoir lire en mode shadow pour enregistrer des recommandations sans
  les appliquer. La documentation sera corrigée pour dire que `L6_ENABLED`
  garde uniquement `apply`/`rollback`.
- Le hash d’audit calculé avant la transition `applied` diffère du hash exporté
  après transition. **Décision retenue : aucun changement de contrat** : L2 utilise
  le hash de l’item exporté. Le validateur de feedback accepte aussi les hashes
  historiques audités. La documentation précisera cette règle.

## 5. Conséquences et compatibilité

- Le GET v1 reste parseable par un consommateur existant : aucun champ retiré,
  renommé ou réordonné dans le corps.
- Les nouveaux en-têtes sont purement additifs et ignorés si le secret n’est pas
  configuré.
- Aucune recommandation n’est appliquée automatiquement du fait de ces
  changements. L2 reste maître de l’acceptation et de l’injection éditoriale.
- Aucune migration n’est jouée sur `joboffers` dans ce lot : preuve par
  `l6:migrate --pretend` et tests SQLite isolés uniquement.
- Aucun fichier L1/L3/L4/L5 n’est modifié.
