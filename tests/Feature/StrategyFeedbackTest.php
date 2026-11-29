<?php

namespace Tests\Feature;

use App\Models\Recommendation;
use App\Models\StrategyFeedback;
use App\Services\Learning\RecommendationService;
use App\Services\Support\ContractSigner;
use Tests\Support\CreatesL6InMemoryDatabase;
use Tests\TestCase;

/** Retour L2 -> L6 : journal l6_* uniquement, statut L6 jamais ecrase. */
class StrategyFeedbackTest extends TestCase
{
    use CreatesL6InMemoryDatabase;

    private const SECRET = 'integration-test-secret';

    protected function setUp(): void
    {
        parent::setUp();
        $this->createL6Database();
        config()->set('ytauto.features.enabled', true);
        config()->set('ytauto.integration.feedback.enabled', true);
        config()->set('ytauto.integration.feedback.require_signature', false);
        config()->set('ytauto.integration.feedback.secret', '');
        config()->set('ytauto.integration.export_secret', '');
    }

    private function appliedRecommendation(): Recommendation
    {
        return Recommendation::create([
            'strategy_key' => 'hook_max_duration',
            'language' => 'fr',
            'scope' => 'scripts futurs',
            'problem' => 'Retention initiale variable.',
            'observation' => 'Les hooks courts retiennent mieux.',
            'evidence' => ['period' => '90 derniers jours'],
            'hypothesis' => ['Hypothese testable'],
            'action' => ['hook_max_duration' => 7],
            'sample_size' => 12,
            'confidence' => 0.82,
            'status' => 'applied',
            'version' => 1,
            'approved_at' => now(),
            'applied_at' => now(),
        ]);
    }

    /** @return array<string, mixed> */
    private function feedbackBody(Recommendation $recommendation, string $event = 'received', array $overrides = []): array
    {
        $item = app(RecommendationService::class)->payloadFor($recommendation);

        return array_merge([
            'contract_version' => RecommendationService::CONTRACT_VERSION,
            'recommendation_id' => $recommendation->id,
            'payload_hash' => $item['payload_hash'],
            'payload' => $item,
            'event' => $event,
            'content_id' => null,
            'content_type' => null,
            'occurred_at' => '2026-11-29T12:00:00+00:00',
            'event_payload' => ['source' => 'test'],
            'source' => 'L2',
            'actor' => 'integration-test',
        ], $overrides);
    }

    /** @param array<string, mixed> $body */
    private function postFeedback(array $body, ?string $timestamp = null, ?string $signature = null, ?string $secret = null)
    {
        $json = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $secret ??= (string) config('ytauto.integration.feedback.secret', '');
        $timestamp ??= now()->toIso8601String();

        if ($signature === null && $secret !== '') {
            $signature = app(ContractSigner::class)->sign($json, $secret, $timestamp)['signature'];
        }

        return $this->call('POST', '/api/v1/strategies/feedback', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_L6_TIMESTAMP' => $timestamp,
            'HTTP_X_L6_SIGNATURE' => $signature ?? '',
        ], $json);
    }

    public function test_export_signature_est_additive_et_le_corps_reste_valide(): void
    {
        $this->appliedRecommendation();
        config()->set('ytauto.integration.export_secret', self::SECRET);

        $response = $this->getJson('/api/v1/strategies');
        $response->assertOk()
            ->assertJsonPath('contract', RecommendationService::CONTRACT_VERSION)
            ->assertJsonPath('count', 1)
            ->assertJsonPath('strategies.0.status', 'applied');

        $timestamp = $response->headers->get(ContractSigner::TIMESTAMP_HEADER);
        $signature = $response->headers->get(ContractSigner::SIGNATURE_HEADER);
        $this->assertNotNull($timestamp);
        $this->assertNotNull($signature);
        $this->assertSame(
            'sha256='.hash_hmac('sha256', $timestamp.'.'.$response->getContent(), self::SECRET),
            $signature
        );

        config()->set('ytauto.integration.export_secret', '');
        $plain = $this->getJson('/api/v1/strategies');
        $plain->assertOk()->assertJsonPath('count', 1);
        $this->assertNull($plain->headers->get(ContractSigner::SIGNATURE_HEADER));
    }

    public function test_retour_est_journalise_idempotent_sans_changer_le_statut(): void
    {
        $recommendation = $this->appliedRecommendation();
        $body = $this->feedbackBody($recommendation);

        $first = $this->postFeedback($body);
        $first->assertCreated()->assertJsonPath('created', true)->assertJsonPath('l6_status', 'applied');
        $key = $first->json('event_key');

        $second = $this->postFeedback($body);
        $second->assertOk()->assertJsonPath('created', false)->assertJsonPath('event_key', $key);

        $this->assertSame(1, StrategyFeedback::count());
        $this->assertSame('applied', $recommendation->fresh()->status);
        $this->assertSame('received', StrategyFeedback::first()->event);
    }

    public function test_retour_est_refuse_sans_flag_et_si_signature_invalide(): void
    {
        $recommendation = $this->appliedRecommendation();
        $body = $this->feedbackBody($recommendation);

        config()->set('ytauto.integration.feedback.enabled', false);
        $this->postFeedback($body)->assertStatus(403);
        $this->assertSame(0, StrategyFeedback::count());

        config()->set('ytauto.integration.feedback.enabled', true);
        config()->set('ytauto.integration.feedback.require_signature', true);
        config()->set('ytauto.integration.feedback.secret', self::SECRET);

        $this->postFeedback($body, now()->toIso8601String(), '', self::SECRET)->assertStatus(401);
        $this->postFeedback($body, now()->toIso8601String(), 'sha256=deadbeef', self::SECRET)->assertStatus(401);
        $this->assertSame(0, StrategyFeedback::count());

        $this->postFeedback($body)->assertCreated();
        $this->assertSame(1, StrategyFeedback::count());
    }

    public function test_retour_valide_hash_statut_et_presence_du_contenu(): void
    {
        $recommendation = $this->appliedRecommendation();

        $badHash = $this->feedbackBody($recommendation, 'received', ['payload_hash' => str_repeat('a', 64)]);
        $this->postFeedback($badHash)->assertStatus(422);

        $unknown = $this->feedbackBody($recommendation, 'received', ['recommendation_id' => 999999]);
        $this->postFeedback($unknown)->assertStatus(422);

        $appliedWithoutContent = $this->feedbackBody($recommendation, 'applied');
        $this->postFeedback($appliedWithoutContent)->assertStatus(422);

        $receivedWithContent = $this->feedbackBody($recommendation, 'received', ['content_id' => 'script-1']);
        $this->postFeedback($receivedWithContent)->assertStatus(422);

        $applied = $this->feedbackBody($recommendation, 'applied', [
            'content_id' => 'script-1',
            'content_type' => 'generated_script',
        ]);
        $this->postFeedback($applied)->assertCreated()
            ->assertJsonPath('recommendation_id', $recommendation->id);

        $stored = StrategyFeedback::first();
        $this->assertSame('applied', $stored->event);
        $this->assertSame('script-1', $stored->l2_content_id);
        $this->assertSame('generated_script', $stored->l2_content_type);
        $l6Tables = app('db')->select("SELECT name FROM sqlite_master WHERE type='table' AND name LIKE 'l6_%'");
        $this->assertGreaterThanOrEqual(6, count($l6Tables));
    }

    public function test_rollback_l2_est_accepte_avec_hash_historique_sans_changer_statut(): void
    {
        $recommendation = $this->appliedRecommendation();
        $historical = app(RecommendationService::class)->payloadFor($recommendation);

        $result = app(RecommendationService::class)->rollback($recommendation->id, 'integration-test');
        $this->assertTrue($result['rolled_back']);

        config()->set('ytauto.integration.feedback.enabled', true);
        $body = $this->feedbackBody($recommendation, 'rollback', [
            'payload' => $historical,
            'payload_hash' => $historical['payload_hash'],
            'content_id' => 'script-rollback',
            'content_type' => 'generated_script',
        ]);

        $this->postFeedback($body)->assertCreated()->assertJsonPath('l6_status', 'rolled_back');
        $this->assertSame('rolled_back', $recommendation->fresh()->status);
        $this->assertSame('rollback', StrategyFeedback::first()->event);
    }
}
