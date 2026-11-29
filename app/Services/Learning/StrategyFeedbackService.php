<?php

namespace App\Services\Learning;

use App\Models\ActionAudit;
use App\Models\Recommendation;
use App\Models\StrategyFeedback;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * Journalise le retour L2 -> L6 sans jamais changer le statut metier :
 * reception, acceptation, refus, application et rollback restent des faits
 * observables par L6, pas des decisions prises a distance.
 */
class StrategyFeedbackService
{
    private const EVENTS = ['received', 'accepted', 'rejected', 'applied', 'rollback'];

    public function record(array $input): array
    {
        if (! config('ytauto.integration.feedback.enabled')) {
            throw new InvalidArgumentException('[L6] Retour L2 desactive (L6_FEEDBACK_ENABLED=false).');
        }

        $contract = (string) ($input['contract_version'] ?? '');
        if ($contract !== RecommendationService::CONTRACT_VERSION) {
            throw new InvalidArgumentException("[L6] Version de contrat inattendue : {$contract}.");
        }

        $event = (string) ($input['event'] ?? '');
        if (! in_array($event, self::EVENTS, true)) {
            throw new InvalidArgumentException("[L6] Evenement de retour non autorise : {$event}.");
        }

        $recommendationId = (int) ($input['recommendation_id'] ?? 0);
        $recommendation = Recommendation::find($recommendationId);
        if ($recommendation === null) {
            throw new InvalidArgumentException("[L6] Recommandation L6 inconnue : {$recommendationId}.");
        }

        if (! in_array($recommendation->status, ['approved', 'applied', 'evaluated', 'rolled_back'], true)) {
            throw new InvalidArgumentException(
                "[L6] Recommandation non exportable (statut {$recommendation->status}) : retour refuse."
            );
        }

        $payloadHash = strtolower(trim((string) ($input['payload_hash'] ?? '')));
        if (preg_match('/^[a-f0-9]{64}$/', $payloadHash) !== 1) {
            throw new InvalidArgumentException('[L6] payload_hash invalide (SHA-256 attendu).');
        }

        $acceptedHashes = [hash('sha256', json_encode(
            $this->coreFor($recommendation),
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        ))];
        $acceptedHashes = array_merge(
            $acceptedHashes,
            ActionAudit::where('recommendation_id', $recommendation->id)
                ->pluck('payload_hash')
                ->map(fn ($h): string => strtolower((string) $h))
                ->all()
        );

        if (! in_array($payloadHash, $acceptedHashes, true)) {
            throw new InvalidArgumentException('[L6] payload_hash ne correspond ni au payload exporte ni a un audit connu.');
        }

        $payload = $input['payload'] ?? null;
        if (! is_array($payload) || $payload === []) {
            throw new InvalidArgumentException('[L6] Payload L6 absent ou invalide.');
        }

        if ((int) ($payload['id'] ?? 0) !== $recommendation->id
            || (string) ($payload['contract_version'] ?? '') !== $contract
            || strtolower((string) ($payload['payload_hash'] ?? '')) !== $payloadHash) {
            throw new InvalidArgumentException('[L6] Payload L6 incoherent avec la recommandation et son hash.');
        }

        $contentId = trim((string) ($input['content_id'] ?? ''));
        if ($event === 'applied' && $contentId === '') {
            throw new InvalidArgumentException('[L6] content_id obligatoire pour un evenement applied.');
        }
        if (in_array($event, ['received', 'accepted', 'rejected'], true) && $contentId !== '') {
            throw new InvalidArgumentException("[L6] content_id interdit pour l'evenement {$event}.");
        }
        if ($contentId !== '' && strlen($contentId) > 190) {
            throw new InvalidArgumentException('[L6] content_id trop long.');
        }

        $rawOccurredAt = (string) ($input['occurred_at'] ?? '');
        try {
            $occurredAt = $rawOccurredAt === '' ? null : Carbon::parse($rawOccurredAt);
        } catch (\Throwable) {
            throw new InvalidArgumentException('[L6] occurred_at doit etre une date ISO-8601 valide.');
        }
        if ($occurredAt === null) {
            throw new InvalidArgumentException('[L6] occurred_at obligatoire.');
        }

        $eventPayload = $input['event_payload'] ?? null;
        if ($eventPayload !== null && ! is_array($eventPayload)) {
            throw new InvalidArgumentException('[L6] event_payload doit etre un objet JSON.');
        }

        $eventKey = hash('sha256', implode('|', [
            $contract,
            (string) $recommendation->id,
            $payloadHash,
            $event,
            $contentId,
            $occurredAt->toIso8601String(),
        ]));

        $existing = StrategyFeedback::where('event_key', $eventKey)->first();
        if ($existing !== null) {
            return [
                'created' => false,
                'event_key' => $eventKey,
                'recommendation_id' => $recommendation->id,
                'l6_status' => $recommendation->status,
            ];
        }

        $feedback = StrategyFeedback::create([
            'recommendation_id' => $recommendation->id,
            'strategy_key' => $recommendation->strategy_key,
            'language' => $recommendation->language,
            'contract_version' => $contract,
            'payload_hash' => $payloadHash,
            'event' => $event,
            'l2_content_id' => $contentId !== '' ? $contentId : null,
            'l2_content_type' => ($input['content_type'] ?? null) !== null && ($input['content_type'] ?? '') !== ''
                ? substr((string) $input['content_type'], 0, 32)
                : null,
            'payload' => $payload,
            'event_payload' => $eventPayload,
            'l2_occurred_at' => $occurredAt,
            'received_at' => now(),
            'source' => substr((string) ($input['source'] ?? 'L2'), 0, 64),
            'actor' => substr((string) ($input['actor'] ?? 'l2-consumer'), 0, 64),
            'event_key' => $eventKey,
        ]);

        return [
            'created' => true,
            'feedback_id' => $feedback->id,
            'event_key' => $eventKey,
            'recommendation_id' => $recommendation->id,
            'l6_status' => $recommendation->status,
        ];
    }

    /** Reproduit exactement les 12 clés couvertes par payload_hash côté L6. */
    private function coreFor(Recommendation $recommendation): array
    {
        $action = $recommendation->action;
        if (! is_array($action) || $action === []) {
            $action = new \stdClass();
        }

        return [
            'id' => (int) $recommendation->id,
            'strategy' => (string) $recommendation->strategy_key,
            'language' => $recommendation->language,
            'scope' => $recommendation->scope,
            'recommendation' => $action,
            'confidence' => (float) $recommendation->confidence,
            'sample_size' => (int) $recommendation->sample_size,
            'status' => (string) $recommendation->status,
            'version' => (int) $recommendation->version,
            'target_system' => 'L2',
            'contract_version' => RecommendationService::CONTRACT_VERSION,
            'evidence_summary' => [
                'problem' => $recommendation->problem,
                'observation' => \Illuminate\Support\Str::limit((string) $recommendation->observation, 240),
                'period' => $recommendation->evidence['period'] ?? null,
            ],
        ];
    }
}
