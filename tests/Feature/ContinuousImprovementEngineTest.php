<?php

namespace Tests\Feature;

use App\Jobs\EvaluateStrategies;
use App\Models\ActionAudit;
use App\Models\Recommendation;
use App\Services\Learning\RecommendationService;
use InvalidArgumentException;
use RuntimeException;
use Tests\Support\CreatesL6InMemoryDatabase;
use Tests\TestCase;

/**
 * Boucle fermee L6 : observation -> approbation -> apply -> export -> evaluation
 * -> rollback. Tout est verifie sur une base SQLite en memoire : aucune
 * connexion possible vers joboffers ou L1-L5.
 */
class ContinuousImprovementEngineTest extends TestCase
{
    use CreatesL6InMemoryDatabase;

    private RecommendationService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createL6Database();
        $this->service = app(RecommendationService::class);
        config()->set('ytauto.features.enabled', true);
        config()->set('ytauto.features.auto_apply', false);
        config()->set('ytauto.features.shadow_mode_days', 14);
    }

    private function approvedRecommendation(string $status = 'approved'): Recommendation
    {
        return Recommendation::create([
            'strategy_key' => 'hook_max_duration',
            'language' => 'fr',
            'scope' => 'scripts futurs',
            'problem' => 'Retention initiale variable.',
            'observation' => 'Les hooks courts retiennent mieux.',
            'evidence' => ['period' => '90 derniers jours', 'sample_size' => 12],
            'hypothesis' => ['Hypothese testable'],
            'action' => ['hook_max_duration' => 7],
            'sample_size' => 12,
            'confidence' => 0.82,
            'status' => $status,
            'version' => 1,
            'approved_at' => now(),
        ]);
    }

    public function test_apply_refuse_sans_drapeau_et_si_statut_non_approuve(): void
    {
        $recommendation = $this->approvedRecommendation('draft');

        config()->set('ytauto.features.enabled', false);
        try {
            $this->service->apply($recommendation->id);
            $this->fail('Apply aurait du etre refuse sans L6_ENABLED.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('L6_ENABLED=false', $e->getMessage());
        }

        config()->set('ytauto.features.enabled', true);
        try {
            $this->service->apply($recommendation->id);
            $this->fail('Apply aurait du etre refuse sur un draft.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('attendu approved', $e->getMessage());
        }

        $this->assertSame(0, ActionAudit::count());
    }

    public function test_apply_approuvee_ecrit_uniquement_l6_et_est_idempotent(): void
    {
        $recommendation = $this->approvedRecommendation();

        $first = $this->service->apply($recommendation->id, 'qa@local');
        $second = $this->service->apply($recommendation->id, 'qa@local');

        $this->assertTrue($first['applied']);
        $this->assertFalse($second['applied']);
        $this->assertSame('already_applied', $second['reason']);
        $this->assertSame($first['audit_id'], $second['audit_id']);
        $this->assertSame('applied', $recommendation->fresh()->status);
        $this->assertNotNull($recommendation->fresh()->applied_at);
        $this->assertSame(1, ActionAudit::count());
        $this->assertSame('L2', ActionAudit::first()->target_system);
        $this->assertSame('qa@local', ActionAudit::first()->actor);
    }

    public function test_export_expose_seulement_approved_et_applied_avec_hash_deterministe(): void
    {
        $this->approvedRecommendation('draft');
        $approved = $this->approvedRecommendation('approved');
        $this->approvedRecommendation('approved'); // reste approved et exportable
        $this->approvedRecommendation('rejected');
        $this->service->apply($approved->id);

        $exported = $this->service->exportStrategies('fr', null);
        $this->assertCount(2, $exported);
        $this->assertEqualsCanonicalizing(['approved', 'applied'], array_column($exported, 'status'));

        $applied = $this->service->exportStrategies('fr', 'applied');
        $this->assertCount(1, $applied);
        $this->assertSame('applied', $applied[0]['status']);
        $this->assertSame(RecommendationService::CONTRACT_VERSION, $applied[0]['contract_version']);
        $this->assertSame('L2', $applied[0]['target_system']);
        $this->assertSame(
            $applied[0]['payload_hash'],
            $this->service->payloadFor($approved->fresh())['payload_hash']
        );

        try {
            $this->service->exportStrategies('fr', 'draft');
            $this->fail('Un appelant ne doit pas pouvoir forcer l\'export des drafts.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('non autorise', $e->getMessage());
        }
    }

    public function test_auto_apply_est_desactive_par_defaut_et_respecte_shadow_mode(): void
    {
        $recommendation = $this->approvedRecommendation();
        $recommendation->update(['approved_at' => now()]);

        config()->set('ytauto.features.auto_apply', false);
        $skipped = $this->service->autoApplyApproved();
        $this->assertTrue($skipped['skipped']);
        $this->assertSame('disabled', $skipped['reason']);
        $this->assertSame(0, ActionAudit::count());

        config()->set('ytauto.features.auto_apply', true);
        $shadow = $this->service->autoApplyApproved();
        $this->assertFalse($shadow['skipped']);
        $this->assertSame(0, $shadow['applied']); // approuvee aujourd'hui : encore en shadow
        $this->assertSame('approved', $recommendation->fresh()->status);

        $recommendation->update(['approved_at' => now()->subDays(15)]);
        $applied = $this->service->autoApplyApproved();
        $this->assertSame(1, $applied['applied']);
        $this->assertSame([$recommendation->id], $applied['ids']);
        $this->assertSame('applied', $recommendation->fresh()->status);
        $this->assertSame('auto', ActionAudit::first()->actor);
    }

    public function test_rollback_retire_la_strategie_du_contrat_et_laisse_un_audit(): void
    {
        $recommendation = $this->approvedRecommendation();
        $this->service->apply($recommendation->id);

        $result = $this->service->rollback($recommendation->id, 'qa@local');

        $this->assertTrue($result['rolled_back']);
        $this->assertSame('rolled_back', $recommendation->fresh()->status);
        $this->assertSame([], $this->service->exportStrategies('fr', null));
        $this->assertEqualsCanonicalizing(
            ['apply', 'rollback'],
            ActionAudit::pluck('action')->all()
        );
    }

    public function test_evaluation_refuse_une_strategie_non_appliquee_et_job_ignore_approved(): void
    {
        $approved = $this->approvedRecommendation();
        $approved->update(['approved_at' => now()->subDays(30)]);

        try {
            $this->service->evaluate($approved);
            $this->fail('Une recommandation seulement approuvee ne doit pas etre evaluee.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('pas encore appliquee', $e->getMessage());
        }

        app(EvaluateStrategies::class)->handle($this->service);
        $this->assertSame('approved', $approved->fresh()->status);
        $this->assertSame(0, \App\Models\RecommendationEvaluation::count());
    }

    public function test_aucune_table_hors_prefixe_l6_n_existe_en_test(): void
    {
        $tables = collect(\Illuminate\Support\Facades\Schema::getTables())
            ->pluck('name')
            ->filter()
            ->all();

        $this->assertNotEmpty($tables);
        foreach ($tables as $table) {
            $this->assertStringStartsWith('l6_', $table, "Table inattendue hors L6 : {$table}");
        }
    }
}
