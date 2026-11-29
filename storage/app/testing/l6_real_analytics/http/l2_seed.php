<?php

/**
 * Seed L2 pour le test HTTP reel : trace recommandation -> script genere.
 * Base SQLite isolee (DB_DATABASE), aucun secret imprime.
 */

$workspace = dirname(__DIR__, 5); // .../laravel-6-analytics-intelligence
$l2Root = dirname($workspace).'/laravel-2-orchestrator';

require $l2Root.'/vendor/autoload.php';
$app = require $l2Root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\L6Recommendation;
use App\Models\L6RecommendationUsage;

$source = json_decode((string) file_get_contents(__DIR__.'/l6_payload.json'), true, 512, JSON_THROW_ON_ERROR);
$payload = $source['payload'];

$recommendation = L6Recommendation::create([
    'l6_recommendation_id' => (int) $payload['id'],
    'dedupe_key' => 'http-test-'.$payload['id'].'-'.$payload['payload_hash'],
    'strategy_key' => $payload['strategy'],
    'language' => $payload['language'],
    'scope' => $payload['scope'],
    'l6_status' => 'approved',
    'version' => (int) $payload['version'],
    'payload_hash' => $payload['payload_hash'],
    'contract_version' => $payload['contract_version'],
    'generated_at' => now(),
    'received_at' => now(),
    'expires_at' => now()->addDay(),
    'decision' => 'accepted',
    'decision_reason' => 'fixture locale : acceptance explicite de test',
    'decision_actor' => 'http-test',
    'decided_at' => now(),
    'confidence' => (float) $payload['confidence'],
    'sample_size' => (int) $payload['sample_size'],
    'payload' => $payload,
    'evidence_summary' => $payload['evidence_summary'] ?? [],
]);

$usage = L6RecommendationUsage::create([
    'recommendation_id' => $recommendation->id,
    'l6_recommendation_id' => (int) $payload['id'],
    'pipeline_run_id' => 9001,
    'generated_script_id' => 4242,
    'language' => $payload['language'],
    'injection_point' => 'editorial_service.prompt',
    'applied_directives' => $payload['recommendation'],
    'result' => 'applied',
    'l6_feedback_state' => 'pending',
]);

file_put_contents(__DIR__.'/l2_seed.json', json_encode([
    'l2_recommendation_id' => $recommendation->id,
    'l6_recommendation_id' => (int) $payload['id'],
    'usage_id' => $usage->id,
    'generated_script_id' => (int) $usage->generated_script_id,
    'content_id' => 'generated_script:'.$usage->generated_script_id,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

echo json_encode([
    'l2_recommendation_id' => $recommendation->id,
    'usage_id' => $usage->id,
    'content_id' => 'generated_script:'.$usage->generated_script_id,
], JSON_UNESCAPED_SLASHES), PHP_EOL;
