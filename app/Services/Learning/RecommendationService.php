<?php

namespace App\Services\Learning;

use App\Models\ActionAudit;
use App\Models\LearningObservation;
use App\Models\Recommendation;
use App\Models\VideoRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

/**
 * RecommendationService — §8.3/§8.5 : recommandations VERSIONNEES, avec
 * evidence, niveau de confiance, statut d'approbation, et EVALUATION
 * (baseline vs productions posterieures). Transmission vers L2/L3 par
 * CONTRAT D'EXPORT JSON versionne — jamais d'ecriture directe L2/L3.
 *
 * Boucle fermee : observation -> draft -> approbation humaine -> apply
 * (etat L6 « applied » + audit) -> export pull par L2 -> evaluation ->
 * retour au moteur d'apprentissage. `apply` ne publie rien et n'ecrit
 * jamais dans L1-L5 : il rend la strategie exportable via le contrat.
 */
class RecommendationService
{
    public const CONTRACT_VERSION = 'ytautomation.l6.strategies/v1';

    public function __construct(private readonly LearningEngine $engine)
    {
    }

    /** Genere des recommandations DRAFT a partir des observations recentes. */
    public function generateFromObservations(string $language): array
    {
        $created = [];
        $observations = LearningObservation::where('language', $language)
            ->where('status', 'new')
            ->where('sample_size', '>=', (int) config('ytauto.learning.min_sample_videos', 8))
            ->where('confidence', '>=', (float) config('ytauto.learning.min_confidence', 0.6))
            ->get();

        foreach ($observations as $observation) {
            $action = $this->actionForTopic($observation->topic, $observation->data ?? []);
            if ($action === null) {
                $observation->status = 'rejected';
                $observation->save();
                continue;
            }

            $existing = Recommendation::where('strategy_key', $action['strategy_key'])
                ->where('language', $language)
                ->whereIn('status', ['draft', 'proposed', 'approved', 'applied'])
                ->first();

            if ($existing) {
                $observation->status = 'used';
                $observation->save();
                continue; // versionnement : une seule ligne active par strategie
            }

            $recommendation = Recommendation::create([
                'strategy_key' => $action['strategy_key'],
                'language' => $language,
                'scope' => $action['scope'] ?? null,
                'problem' => $action['problem'],
                'observation' => $observation->description,
                'evidence' => [
                    'observation_id' => $observation->id,
                    'data' => $observation->data,
                    'period' => '90 derniers jours',
                    'sample_size' => $observation->sample_size,
                ],
                'hypothesis' => $action['hypothesis'],
                'action' => $action['action'],
                'sample_size' => $observation->sample_size,
                'confidence' => $observation->confidence,
                'status' => 'draft',
                'version' => 1,
            ]);

            $observation->status = 'used';
            $observation->save();
            $created[] = $recommendation->id;
        }

        return ['language' => $language, 'created' => count($created), 'ids' => $created];
    }

    /** Traduction observation -> action concrete (exemples documentes §8.5). */
    private function actionForTopic(string $topic, array $data): ?array
    {
        return match ($topic) {
            'hook_duration' => [
                'strategy_key' => 'hook_max_duration',
                'problem' => 'La retention initiale varie selon la longueur du hook.',
                'hypothesis' => 'Un hook plus direct (premiere phrase courte presentant le poste) ameliore la retention initiale.',
                'action' => ['hook_max_duration' => 7, 'job_intro_priority' => 'high', 'present_job_first' => true],
                'scope' => 'scripts futurs',
            ],
            'script_length' => [
                'strategy_key' => 'script_target_length',
                'problem' => 'Le pourcentage moyen regarde varie avec la longueur du script.',
                'hypothesis' => 'Un script plus concis retient davantage l\'audience.',
                'action' => ['script_target_chars' => 900, 'sections_max' => 6],
                'scope' => 'scripts futurs',
            ],
            'salary_disclosed' => [
                'strategy_key' => 'salary_position',
                'problem' => 'L\'engagement differe selon la presentation du salaire.',
                'hypothesis' => 'Presenter le salaire tot dans la video ameliore l\'engagement lorsque l\'offre le publie.',
                'action' => ['salary_position' => 'early_when_available'],
                'scope' => 'scripts futurs',
            ],
            'thumbnail_contrast' => [
                'strategy_key' => 'thumbnail_contrast_target',
                'problem' => 'Le CTR des miniatures varie avec le contraste.',
                'hypothesis' => 'Un contraste superieur ameliore la lisibilite sur petits ecrans et le CTR.',
                'action' => ['thumbnail_min_contrast_rms' => 55, 'text_height_min_ratio' => 0.05],
                'scope' => 'miniatures futures',
            ],
            default => null,
        };
    }

    /** Approbation manuelle (operateur) : draft/proposed -> approved. */
    public function approve(int $recommendationId): Recommendation
    {
        $recommendation = Recommendation::findOrFail($recommendationId);
        if (! in_array($recommendation->status, ['draft', 'proposed'], true)) {
            throw new RuntimeException(
                "[L6] Approbation refusee : statut {$recommendation->status} (attendu draft/proposed)."
            );
        }

        $recommendation->status = 'approved';
        $recommendation->approved_at = now();
        $recommendation->evaluation = null;
        $recommendation->save();

        return $recommendation;
    }

    public function reject(int $recommendationId): Recommendation
    {
        $recommendation = Recommendation::findOrFail($recommendationId);
        if (in_array($recommendation->status, ['applied', 'evaluated', 'rolled_back'], true)) {
            throw new RuntimeException(
                "[L6] Rejet refusee : statut terminal {$recommendation->status}. Utiliser rollback."
            );
        }

        $recommendation->status = 'rejected';
        $recommendation->save();

        return $recommendation;
    }

    /**
     * Apply GUARDE : approved -> applied + audit immuable.
     * L6_ENABLED doit etre vrai. Aucun appel reseau, aucune ecriture
     * L1-L5 : l'action est seulement rendue exportable via le contrat.
     */
    public function apply(int $recommendationId, string $actor = 'operator'): array
    {
        $this->assertEnabled();

        $recommendation = Recommendation::findOrFail($recommendationId);
        if ($recommendation->status === 'applied') {
            $audit = ActionAudit::where('recommendation_id', $recommendation->id)
                ->where('action', 'apply')
                ->latest('id')
                ->first();

            return [
                'applied' => false,
                'reason' => 'already_applied',
                'audit_id' => $audit?->id,
                'recommendation_id' => $recommendation->id,
            ];
        }

        if ($recommendation->status === 'revoked' || $recommendation->revoked_at !== null) {
            return ['applied' => false, 'reason' => 'revoked', 'recommendation_id' => $recommendation->id];
        }

        if ($recommendation->expires_at !== null && $recommendation->expires_at->lte(now())) {
            return ['applied' => false, 'reason' => 'expired', 'recommendation_id' => $recommendation->id];
        }

        if ($recommendation->status !== 'approved') {
            return [
                'applied' => false,
                'reason' => 'not_approved',
                'status' => $recommendation->status,
                'recommendation_id' => $recommendation->id,
            ];
        }

        $shadowDays = (int) config('ytauto.features.shadow_mode_days', 14);
        if ($recommendation->approved_at === null || $recommendation->approved_at->gt(now()->subDays($shadowDays))) {
            return [
                'applied' => false,
                'reason' => 'shadow_period',
                'recommendation_id' => $recommendation->id,
                'approved_at' => $recommendation->approved_at?->toIso8601String(),
                'shadow_days' => $shadowDays,
            ];
        }

        if ((int) $recommendation->sample_size < (int) config('ytauto.learning.min_sample_videos', 8)
            || (float) $recommendation->confidence < (float) config('ytauto.learning.min_confidence', 0.6)) {
            return [
                'applied' => false,
                'reason' => 'insufficient_data',
                'recommendation_id' => $recommendation->id,
                'sample_size' => (int) $recommendation->sample_size,
                'confidence' => (float) $recommendation->confidence,
            ];
        }

        $payload = $this->payloadFor($recommendation);
        $hash = $payload['payload_hash'];

        return DB::transaction(function () use ($recommendation, $payload, $hash, $actor) {
            $before = $recommendation->status;
            $recommendation->status = 'applied';
            $recommendation->applied_at = now();
            $recommendation->save();

            $audit = ActionAudit::create([
                'recommendation_id' => $recommendation->id,
                'strategy_key' => $recommendation->strategy_key,
                'language' => $recommendation->language,
                'target_system' => 'L2',
                'action' => 'apply',
                'status_before' => $before,
                'status_after' => 'applied',
                'payload' => $payload,
                'payload_hash' => $hash,
                'contract_version' => self::CONTRACT_VERSION,
                'actor' => $actor,
                'result' => 'etat L6 applied ; export pull par L2 uniquement (aucune ecriture externe)',
            ]);

            return [
                'applied' => true,
                'audit_id' => $audit->id,
                'recommendation_id' => $recommendation->id,
                'payload_hash' => $hash,
                'target_system' => 'L2',
            ];
        });
    }

    /**
     * Application automatique OPTIONNELLE :ouverte uniquement si L6_ENABLED
     * ET L6_AUTO_APPLY sont vrais, et apres la periode d'observation.
     * Ne modifie que des lignes l6_* et ne publie rien.
     */
    public function autoApplyApproved(string $actor = 'auto'): array
    {
        if (! config('ytauto.features.enabled') || ! config('ytauto.features.auto_apply')) {
            return ['skipped' => true, 'reason' => 'disabled', 'eligible' => 0, 'applied' => 0, 'ids' => []];
        }

        $cutoff = now()->subDays((int) config('ytauto.features.shadow_mode_days', 14));
        $candidates = Recommendation::where('status', 'approved')
            ->whereNotNull('approved_at')
            ->where('approved_at', '<=', $cutoff)
            ->where(function ($q) { $q->whereNull('expires_at')->orWhere('expires_at', '>', now()); })
            ->whereNull('revoked_at')
            ->orderBy('id')
            ->get();

        $ids = [];
        $blocked = [];
        foreach ($candidates as $recommendation) {
            $result = $this->apply($recommendation->id, $actor);
            if ($result['applied']) {
                $ids[] = $recommendation->id;
            } else {
                $blocked[] = ['id' => $recommendation->id, 'reason' => $result['reason'] ?? 'blocked'];
            }
        }

        return [
            'skipped' => false,
            'reason' => null,
            'eligible' => $candidates->count(),
            'applied' => count($ids),
            'ids' => $ids,
            'blocked' => $blocked,
        ];
    }

    /** Rollback interne : applied -> rolled_back, sans toucher a L2/L3/L4. */
    public function rollback(int $recommendationId, string $actor = 'operator'): array
    {
        $this->assertEnabled();

        $recommendation = Recommendation::findOrFail($recommendationId);
        if ($recommendation->status !== 'applied') {
            throw new RuntimeException(
                "[L6] Rollback refuse : statut {$recommendation->status} (attendu applied)."
            );
        }

        $payload = $this->payloadFor($recommendation);

        return DB::transaction(function () use ($recommendation, $payload, $actor) {
            $before = $recommendation->status;
            $recommendation->status = 'rolled_back';
            $recommendation->save();

            $audit = ActionAudit::create([
                'recommendation_id' => $recommendation->id,
                'strategy_key' => $recommendation->strategy_key,
                'language' => $recommendation->language,
                'target_system' => 'L2',
                'action' => 'rollback',
                'status_before' => $before,
                'status_after' => 'rolled_back',
                'payload' => $payload,
                'payload_hash' => $payload['payload_hash'],
                'contract_version' => self::CONTRACT_VERSION,
                'actor' => $actor,
                'result' => 'strategie retiree du contrat ; L2 doit cesser de la consommer',
            ]);

            return [
                'rolled_back' => true,
                'audit_id' => $audit->id,
                'recommendation_id' => $recommendation->id,
            ];
        });
    }

    /**
     * Contrat d'EXPORT pour L2/L3 (lecture, jamais d'ecriture directe) :
     * GET /api/v1/strategies?language=fr&status=applied
     *
     * Seuls les statuts approuve/applique sont exposables : les drafts ne
     * doivent jamais sortir, meme si un appelant force `?status=draft`.
     */
    public function exportStrategies(?string $language, ?string $status): array
    {
        $allowed = ['approved', 'applied'];
        if ($status === null || $status === '') {
            $statuses = $allowed;
        } elseif (in_array($status, $allowed, true)) {
            $statuses = [$status];
        } else {
            throw new InvalidArgumentException(
                "[L6] Statut d'export non autorise : {$status}. Statuts permis : ".implode(', ', $allowed)
            );
        }

        return Recommendation::query()
            ->whereIn('status', $statuses)
            ->when($language !== null && $language !== '', fn ($q) => $q->where('language', $language))
            ->orderBy('language')
            ->orderBy('strategy_key')
            ->orderByDesc('version')
            ->limit((int) config('ytauto.features.export_limit', 200))
            ->get()
            ->map(fn (Recommendation $r) => $this->payloadFor($r))
            ->all();
    }

    /** Charge utile deterministe et versionnee d'une strategie. */
    public function payloadFor(Recommendation $recommendation): array
    {
        $action = $recommendation->action;
        if (! is_array($action) || $action === []) {
            $action = new \stdClass();
        }

        $core = [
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
            'contract_version' => self::CONTRACT_VERSION,
            'expires_at' => $recommendation->expires_at?->toIso8601String(),
            'revoked_at' => $recommendation->revoked_at?->toIso8601String(),
            'revocation_reason' => $recommendation->revocation_reason,
            'evidence_summary' => [
                'problem' => $recommendation->problem,
                'observation' => Str::limit((string) $recommendation->observation, 240),
                'period' => $recommendation->evidence['period'] ?? null,
            ],
        ];

        $core['payload_hash'] = hash('sha256', json_encode(
            $core,
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        ));

        return $core;
    }

    /** Evaluation : productions posterieures a l'application de la strategie. */
    public function evaluate(Recommendation $recommendation): \App\Models\RecommendationEvaluation
    {
        if ($recommendation->status !== 'applied' || $recommendation->applied_at === null) {
            throw new RuntimeException(
                "[L6] Evaluation refusee : la strategie n'est pas encore appliquee."
            );
        }

        $language = $recommendation->language ?? 'fr';
        $appliedAt = $recommendation->applied_at;

        // Baseline : videos anterieures (>= 20 vues, fenetre comparable).
        $baseline = $this->cohortMetric($language, now()->subDays(90), $appliedAt);
        // Variante : videos posterieures (>= 20 vues).
        $variant = $this->cohortMetric($language, $appliedAt, now());

        $minSample = (int) config('ytauto.learning.min_sample_videos', 8);
        if ($baseline['n'] >= $minSample && $variant['n'] >= $minSample) {
            $improvement = $baseline['mean'] > 0 ? ($variant['mean'] - $baseline['mean']) / $baseline['mean'] : 0;
            $result = match (true) {
                $improvement > 0.08 => 'confirmed',
                $improvement < -0.05 => 'negative',
                default => 'inconclusive',
            };
        } else {
            $result = 'inconclusive'; // echantillons insuffisants : HONNETE
        }

        $evaluation = \App\Models\RecommendationEvaluation::create([
            'recommendation_id' => $recommendation->id,
            'baseline' => $baseline,
            'variant' => $variant,
            'period_start' => $appliedAt->toDateString(),
            'period_end' => now()->toDateString(),
            'result' => $result,
            'metrics' => [
                'metric' => 'average_view_percentage (moyenne cohortes, >= 20 vues/video)',
                'baseline_mean' => round($baseline['mean'], 3),
                'variant_mean' => round($variant['mean'], 3),
            ],
            'measured_at' => now(),
        ]);

        $recommendation->evaluation = [
            'result' => $result,
            'baseline_mean' => round($baseline['mean'], 3),
            'variant_mean' => round($variant['mean'], 3),
            'n_baseline' => $baseline['n'],
            'n_variant' => $variant['n'],
        ];
        $recommendation->save();

        return $evaluation;
    }

    /** Metrique de cohorte : averageViewPercentage moyen (Analytics API). */
    private function cohortMetric(string $language, $from, $to): array
    {
        $rows = DB::table('l6_analytics_snapshots')
            ->join('l6_videos', 'l6_videos.id', '=', 'l6_analytics_snapshots.video_id')
            ->where('l6_videos.language', $language)
            ->whereBetween('l6_videos.published_at', [$from, $to])
            ->where('l6_analytics_snapshots.views', '>=', 20)
            ->whereNotNull('l6_analytics_snapshots.average_view_percentage')
            ->get(['l6_analytics_snapshots.average_view_percentage as pct']);

        $values = $rows->pluck('pct')->map(fn ($v) => (float) $v)->all();

        return [
            'n' => count($values),
            'mean' => count($values) > 0 ? array_sum($values) / count($values) : 0.0,
            'definition' => 'videos publiees dans la periode, dernier snapshot >= 20 vues',
        ];
    }

    private function assertEnabled(): void
    {
        if (! config('ytauto.features.enabled')) {
            throw new RuntimeException(
                '[L6] Boucle d\'amelioration desactivee (L6_ENABLED=false) : aucune decision exportable.'
            );
        }
    }
}
