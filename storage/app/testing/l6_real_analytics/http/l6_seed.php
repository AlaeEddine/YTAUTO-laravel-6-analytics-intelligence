<?php

/**
 * Seed L6 pour le test HTTP reel L2 -> L6.
 * Base fichier isolee (L6_SQLITE_FILE), aucune valeur de secret imprimee.
 */

$root = dirname(__DIR__, 5);
require $root.'/vendor/autoload.php';

$app = require $root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\ActionAudit;
use App\Models\Recommendation;
use App\Services\Learning\RecommendationService;

$recommendation = Recommendation::create([
    'strategy_key' => 'hook_max_duration',
    'language' => 'fr',
    'scope' => 'channel:fr',
    'problem' => 'Hook trop long sur la chaine FR (test HTTP isole).',
    'observation' => 'Observation de test, aucun appel YouTube reel.',
    'evidence' => ['period' => '2026-11-01..2026-11-14', 'source' => 'fixture-locale'],
    'hypothesis' => ['expected' => 'meilleure retention initiale'],
    'action' => ['hook_max_duration' => 7],
    'sample_size' => 12,
    'confidence' => 0.75,
    'status' => 'approved',
    'version' => 1,
    'approved_at' => now(),
]);

$payload = app(RecommendationService::class)->payloadFor($recommendation);

// Hash historique audite : le contrat accepte le hash courant OU un hash deja
// audite, sans jamais reecrire le statut metier de la recommandation.
$historicalPayload = $payload;
unset($historicalPayload['payload_hash']); // le hash couvre le coeur, pas lui-meme
$historicalPayload['action'] = ['hook_max_duration' => 6];
$historicalHash = hash('sha256', json_encode(
    $historicalPayload,
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
));
ActionAudit::create([
    'recommendation_id' => $recommendation->id,
    'strategy_key' => $recommendation->strategy_key,
    'language' => $recommendation->language,
    'action' => 'apply',
    'status_before' => 'approved',
    'status_after' => 'applied',
    'payload' => $historicalPayload,
    'payload_hash' => $historicalHash,
    'contract_version' => RecommendationService::CONTRACT_VERSION,
    'actor' => 'http-test-seed',
    'result' => 'fixture historique (aucune application reelle)',
]);

file_put_contents(__DIR__.'/l6_payload.json', json_encode([
    'payload' => $payload,
    'historical_payload_hash' => $historicalHash,
    'contract' => RecommendationService::CONTRACT_VERSION,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

echo json_encode([
    'recommendation_id' => $recommendation->id,
    'status' => $recommendation->status,
    'contract' => RecommendationService::CONTRACT_VERSION,
    'payload_hash' => $payload['payload_hash'],
    'historical_hash_created' => true,
], JSON_UNESCAPED_SLASHES), PHP_EOL;
