# API Integration Decisions — YTautomation L6

## D1 — Analytics API : IMPLÉMENTER (rapports ciblés)

- Métriques par vidéo/jour + retention (100 points, filtre vidéo unique) +
  deviceType (rapport documenté) + topVideos (≤ 200, sort obligatoire).
- `ids=channel=={id}` avec l'ID réel de `l4_channels` (jamais `MINE` implicite,
  jamais déduit du contenu).
- Le scope monétaire n'est pas demandé (aucune métrique de revenu utilisée).

## D2 — Reporting API : IMPLÉMENTER (portée miniatures §7.3.C/D)

- `reportTypes.list` AVANT toute création : les types `channel_reach_basic_a1`
  / `channel_reach_combined_a1` ne sont codés nulle part en dur dans le flux :
  ils sont demandés seulement s'ils apparaissent dans la liste renvoyée pour
  la chaîne authentifiée (sinon : avertissement explicite, pas d'erreur
  silencieuse).
- Import CSV idempotent (chaine, video, jour) ; **backfill = nouvel id** :
  la correction remplace la période (le rapport le plus récent par createTime
  gagne ; l'historique des corrections YouTube est conservé).
- Périodicité : poll 30 min avec `createdAfter` incrémental ; absence
  temporaire ≠ absence définitive (24-48 h documentées).

## D3 — Séparation mesures / calculs / simulations (§7.6, §7.12)

| Base | Contenu | Étiquette |
|---|---|---|
| measured | vues, watch, retention, deviceType, impressions, CTR (API) | `measured` |
| calculated | scores éditoriaux/techniques, cohortes, corrélation | `calculated` |
| simulation | lisibilité petits écrans (downscale), scores miniatures | `simulation` |

Un score de simulation n'est JAMAIS présenté comme une mesure YouTube ;
`l6_video_scores.basis` l'enregistre structurellement.

## D4 — Learning : déterministe d'abord (§8.2/§8.4)

- Statistiques descriptives + Pearson + cohortes minimales EN CODE.
- « Données insuffisantes » = résultat valide (observation stockée).
- LLM optionnel non intégré au moteur (aucun abonnement obligatoire) ;
  aucune invention de chiffres possible par construction.

## D5 — Transmission vers L2/L3 : CONTRAT JSON, pas d'écriture

- `GET http://l6.ytauto.local/api/v1/strategies?language=fr&status=approved`
  (lecture seule, versionnée : `ytautomation.l6.strategies/v1`).
- L6 n'écrit JAMAIS dans L2/L3 ; l'approbation humaine précède tout usage
  (`approved` uniquement dans le contrat d'export).

## D6 — Refusé / non supporté (déclaré)

| Fonctionnalité | Statut | Motif |
|---|---|---|
| Métriques monétaires | non demandé | scope inutile, chaîne non YPP possible (403 documenté) |
| PKCE Google | non activé | non documenté pour web-server flow |
| Lecture analytics hors des fenêtres stables | évité | données YouTube non figées ; fenêtres J-3..J-1 |
| Corrélation causale rétention/CTA | interdit | corrélation ≠ causalité (texte affiché) |
