<?php

/**
 * Scenarios HTTP REELS L2 -> L6 sur 127.0.0.1.
 * Aucun Http::fake(), aucun appel YouTube, aucune base de production.
 * Les secrets de test ne sont jamais imprimes.
 */

$workspace = dirname(__DIR__, 5);
$l2Root = dirname($workspace).'/laravel-2-orchestrator';

require $l2Root.'/vendor/autoload.php';
$app = require $l2Root.'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

use App\Models\L6RecommendationEvent;
use App\Services\L6\L6IntegrationException;
use App\Services\L6\L6StrategyClient;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

$source = json_decode((string) file_get_contents(__DIR__.'/l6_payload.json'), true, 512, JSON_THROW_ON_ERROR);
$seed = json_decode((string) file_get_contents(__DIR__.'/l2_seed.json'), true, 512, JSON_THROW_ON_ERROR);
$payload = $source['payload'];

$results = [];
$check = static function (string $name, bool $ok, string $detail = '') use (&$results): void {
    $results[] = ['scenario' => $name, 'ok' => $ok, 'detail' => $detail];
};

$sign = static function (string $body, string $secret, ?string $timestamp = null): array {
    $timestamp ??= now()->toIso8601String();

    return [
        'X-L6-Timestamp' => $timestamp,
        'X-L6-Signature' => 'sha256='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
    ];
};

$encode = static fn (array $data): string => json_encode(
    $data,
    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
);

$base = rtrim((string) config('l6_integration.base_url'), '/');
$secret = (string) config('l6_integration.feedback_secret');
$event = [
    'contract_version' => $payload['contract_version'],
    'recommendation_id' => (int) $payload['id'],
    'payload_hash' => $payload['payload_hash'],
    'payload' => $payload,
    'event' => 'applied',
    'content_id' => $seed['content_id'],
    'content_type' => 'generated_script',
    'occurred_at' => now()->toIso8601String(),
    'event_payload' => [
        'pipeline_run_id' => 9001,
        'generated_script_id' => $seed['generated_script_id'],
    ],
    'idempotency_key' => 'http-scenario-'.$payload['id'],
    'source' => 'L2',
    'actor' => 'http-test',
];

$eventKey = hash('sha256', implode('|', [
    $event['contract_version'],
    (string) $event['recommendation_id'],
    $event['payload_hash'],
    $event['event'],
    $event['content_id'],
    Carbon::parse($event['occurred_at'])->toIso8601String(),
]));

$client = app(L6StrategyClient::class);

// 1) Export contractuel, signe, lisible en shadow mode (L6_ENABLED=false).
try {
    $export = $client->fetchStrategies();
    $check(
        'export_contrat_v1_lisible_shadow',
        $export['contract'] === $payload['contract_version']
            && (int) $export['count'] === count($export['strategies'])
            && (int) $export['count'] >= 1,
        'contract='.$export['contract'].' count='.$export['count']
    );
} catch (Throwable $e) {
    $check('export_contrat_v1_lisible_shadow', false, get_class($e).': '.$e->getMessage());
}

// 2) Le corps d'export ne contient aucun secret ni token.
try {
    $raw = Http::timeout(5)->acceptJson()->get($base.(string) config('l6_integration.export_path'));
    $body = strtolower($raw->body());
    $leaks = array_values(array_filter(
        ['client_secret', 'access_token', 'refresh_token', 'api_key', 'authorization'],
        static fn (string $needle): bool => str_contains($body, $needle)
    ));
    $check('export_sans_secret', $raw->successful() && $leaks === [], 'fuites='.implode(',', $leaks));
} catch (Throwable $e) {
    $check('export_sans_secret', false, $e->getMessage());
}

// 3) Dashboard non public : redirection vers /login sans session.
try {
    $protected = Http::timeout(5)->withoutRedirecting()->get($base.'/connections');
    $location = (string) $protected->header('Location', '');
    $check(
        'dashboard_protege',
        in_array($protected->status(), [302, 401], true) && str_contains($location, '/login'),
        'http='.$protected->status().' location='.$location
    );
} catch (Throwable $e) {
    $check('dashboard_protege', false, $e->getMessage());
}

// 4) Retour applique valide, avec HMAC et acknowledgement complet.
$record = L6RecommendationEvent::firstOrCreate(['event_key' => $eventKey], [
    'recommendation_id' => $seed['l2_recommendation_id'],
    'l6_recommendation_id' => (int) $payload['id'],
    'event' => 'applied',
    'l2_content_id' => $seed['content_id'],
    'l2_content_type' => 'generated_script',
    'event_payload' => $event['event_payload'],
    'feedback_status' => 'pending',
]);

try {
    $ack = $client->sendFeedback($event);
    $record->forceFill([
        'feedback_status' => 'sent',
        'feedback_response' => $ack,
        'attempts' => (int) $record->attempts + 1,
        'sent_at' => now(),
    ])->save();

    $check(
        'feedback_hmac_valide_ack',
        ($ack['created'] ?? null) === true
            && ($ack['event_key'] ?? null) === $eventKey
            && ($ack['l6_status'] ?? null) === 'approved'
            && ($ack['contract'] ?? null) === $payload['contract_version'],
        'created='.var_export($ack['created'] ?? null, true).' status='.($ack['l6_status'] ?? '?')
    );
    $check(
        'feedback_lien_contenu_L2',
        $record->fresh()->feedback_status === 'sent'
            && $record->fresh()->l2_content_id === $seed['content_id'],
        'content_id='.$record->fresh()->l2_content_id
    );
} catch (Throwable $e) {
    $check('feedback_hmac_valide_ack', false, get_class($e).': '.$e->getMessage());
    $check('feedback_lien_contenu_L2', false, 'feedback non envoyé');
}

// 5) Idempotence : rejeu strictement identique -> 200 created=false.
try {
    $replay = $client->sendFeedback($event);
    $check(
        'feedback_idempotent',
        ($replay['created'] ?? null) === false && ($replay['event_key'] ?? null) === $eventKey,
        'created='.var_export($replay['created'] ?? null, true)
    );
} catch (Throwable $e) {
    $check('feedback_idempotent', false, $e->getMessage());
}

// Le statut L6 ne doit jamais etre modifie par un retour L2, ni en shadow.
try {
    $pdo = new PDO('sqlite:'.(string) getenv('L6_SQLITE_FILE'));
    $status = (string) $pdo->query('SELECT status FROM l6_recommendations WHERE id='.(int) $payload['id'])->fetchColumn();
    $feedbackRows = (int) $pdo->query('SELECT COUNT(*) FROM l6_strategy_feedback WHERE event_key='.$pdo->quote($eventKey))->fetchColumn();
    $contentId = (string) $pdo->query('SELECT l2_content_id FROM l6_strategy_feedback WHERE event_key='.$pdo->quote($eventKey))->fetchColumn();
    $check('statut_L6_inchange', $status === 'approved', 'status='.$status);
    $check('feedback_unique_en_L6', $feedbackRows === 1, 'lignes='.$feedbackRows);
    $check('feedback_persiste_avec_content_id', $contentId === $seed['content_id'], 'content_id='.$contentId);
} catch (Throwable $e) {
    $check('statut_L6_inchange', false, $e->getMessage());
    $check('feedback_unique_en_L6', false, $e->getMessage());
    $check('feedback_persiste_avec_content_id', false, $e->getMessage());
}

// 6) Refus d'un retour non signe, meme avec L6_ENABLED=false (shadow).
try {
    $url = $base.(string) config('l6_integration.feedback_path');
    $body = $encode($event);
    $unsigned = Http::timeout(5)
        ->withHeaders(['Accept' => 'application/json'])
        ->withBody($body, 'application/json')
        ->post($url);
    $check('signature_absente_refusee', $unsigned->status() === 401, 'http='.$unsigned->status());
} catch (Throwable $e) {
    $check('signature_absente_refusee', false, $e->getMessage());
}

// 7) Signature invalide.
try {
    $bad = Http::timeout(5)
        ->withHeaders([
            'Accept' => 'application/json',
            'X-L6-Timestamp' => now()->toIso8601String(),
            'X-L6-Signature' => 'sha256='.str_repeat('0', 64),
        ])
        ->withBody($body, 'application/json')
        ->post($url);
    $check('signature_invalide_refusee', $bad->status() === 401, 'http='.$bad->status());
} catch (Throwable $e) {
    $check('signature_invalide_refusee', false, $e->getMessage());
}

// 8) Anti-rejeu : horodatage ancien correctement signe.
try {
    $staleTimestamp = now()->subHour()->toIso8601String();
    $stale = Http::timeout(5)
        ->withHeaders($sign($body, $secret, $staleTimestamp) + ['Accept' => 'application/json'])
        ->withBody($body, 'application/json')
        ->post($url);
    $check('timestamp_perime_refuse', $stale->status() === 401, 'http='.$stale->status());
} catch (Throwable $e) {
    $check('timestamp_perime_refuse', false, $e->getMessage());
}

// 9) Version de contrat incompatibile refusee (cote L6).
try {
    $wrong = $event;
    $wrong['contract_version'] = 'ytautomation.l6.strategies/v2';
    $wrong['payload']['contract_version'] = $wrong['contract_version'];
    $wrongBody = $encode($wrong);
    $wrongResponse = Http::timeout(5)
        ->withHeaders($sign($wrongBody, $secret) + ['Accept' => 'application/json'])
        ->withBody($wrongBody, 'application/json')
        ->post($url);
    $check('version_contrat_incompatibile_refusee', $wrongResponse->status() === 422, 'http='.$wrongResponse->status());
} catch (Throwable $e) {
    $check('version_contrat_incompatibile_refusee', false, $e->getMessage());
}

// 10) Hash historique audite accepte (compatibilite contractuelle additive).
try {
    $historical = $event;
    $historical['payload_hash'] = $source['historical_payload_hash'];
    $historical['payload']['payload_hash'] = $historical['payload_hash'];
    $historical['occurred_at'] = now()->addSecond()->toIso8601String();
    $historicalBody = $encode($historical);
    $historicalResponse = Http::timeout(5)
        ->withHeaders($sign($historicalBody, $secret) + ['Accept' => 'application/json'])
        ->withBody($historicalBody, 'application/json')
        ->post($url);
    $check('hash_historique_audite_accepte', $historicalResponse->status() === 201, 'http='.$historicalResponse->status());
} catch (Throwable $e) {
    $check('hash_historique_audite_accepte', false, $e->getMessage());
}

// 11) Indisponibilite temporaire : port ferme, retry desactive.
config()->set('l6_integration.base_url', 'http://127.0.0.1:9');
config()->set('l6_integration.retry', 0);
config()->set('l6_integration.timeout_seconds', 1);
try {
    $client->fetchStrategies();
    $check('indisponibilite_temporaire_detectee', false, 'aucune exception levee');
} catch (L6IntegrationException $e) {
    $check('indisponibilite_temporaire_detectee', str_contains($e->getMessage(), 'indisponible'), $e->getMessage());
} catch (Throwable $e) {
    $check('indisponibilite_temporaire_detectee', false, get_class($e).': '.$e->getMessage());
}

// 12) Timeout reel contre un serveur local qui dort deliberement.
config()->set('l6_integration.base_url', 'http://127.0.0.1:8124');
try {
    $client->fetchStrategies();
    $check('timeout_local_detecte', false, 'aucune exception levee');
} catch (L6IntegrationException $e) {
    $check('timeout_local_detecte', str_contains($e->getMessage(), 'indisponible'), $e->getMessage());
} catch (Throwable $e) {
    $check('timeout_local_detecte', false, get_class($e).': '.$e->getMessage());
}

// 13) Incompatibilite de version cote consommateur L2 (sans toucher L6).
config()->set('l6_integration.base_url', $base);
config()->set('l6_integration.allowed_contracts', ['ytautomation.l6.strategies/v2']);
try {
    $client->fetchStrategies();
    $check('version_contrat_refusee_par_L2', false, 'aucune exception levee');
} catch (L6IntegrationException $e) {
    $check('version_contrat_refusee_par_L2', str_contains($e->getMessage(), 'contrat non reconnu'), $e->getMessage());
} catch (Throwable $e) {
    $check('version_contrat_refusee_par_L2', false, get_class($e).': '.$e->getMessage());
}

$failed = array_values(array_filter($results, static fn (array $r): bool => ! $r['ok']));
$output = [
    'environment' => 'boucle locale 127.0.0.1, SQLite isole, aucun secret affiche',
    'shadow_mode' => 'L6_ENABLED=false cote serveur',
    'scenarios' => $results,
    'passed' => count($results) - count($failed),
    'failed' => count($failed),
];

file_put_contents(__DIR__.'/http_scenarios_result.json', json_encode(
    $output,
    JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
), LOCK_EX);

echo json_encode($output, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), PHP_EOL;

exit($failed === [] ? 0 : 1);
