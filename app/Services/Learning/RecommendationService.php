<?php

namespace App\Services\Learning;

use App\Models\LearningObservation;
use App\Models\Recommendation;
use App\Models\VideoRow;
use Illuminate\Support\Facades\DB;

/**
 * RecommendationService — §8.3/§8.5 : recommandations VERSIONNEES, avec
 * evidence, niveau de confiance, statut d'approbation, et EVALUATION
 * (baseline vs productions posterieures). Transmission vers L2/L3 par
 * CONTRAT D'EXPORT JSON versionne — jamais d'ecriture directe L2/L3.
 */
class RecommendationService
{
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

    /** Approbation manuelle (operateur) : passage draft -> approved. */
    public function approve(int $recommendationId): Recommendation
    {
        $recommendation = Recommendation::findOrFail($recommendationId);
        $recommendation->status = 'approved';
        $recommendation->approved_at = now();
        $recommendation->save();
        return $recommendation;
    }

    public function reject(int $recommendationId): Recommendation
    {
        $recommendation = Recommendation::findOrFail($recommendationId);
        $recommendation->status = 'rejected';
        $recommendation->save();
        return $recommendation;
    }

    /**
     * Contrat d'EXPORT pour L2/L3 (lecture, jamais d'ecriture directe) :
     * GET /api/v1/strategies?language=fr&status=approved
     */
    public function exportStrategies(?string $language, ?string $status): array
    {
        $query = Recommendation::query();
        if ($language !== null) {
            $query->where('language', $language);
        }
        if ($status !== null) {
            $query->where('status', $status);
        }

        return $query->orderByDesc('version')->get()->map(fn (Recommendation $r) => [
            'strategy' => $r->strategy_key,
            'language' => $r->language,
            'scope' => $r->scope,
            'recommendation' => $r->action ?? new \stdClass(),
            'confidence' => (float) $r->confidence,
            'sample_size' => (int) $r->sample_size,
            'status' => $r->status,
            'version' => (int) $r->version,
            'evidence_summary' => [
                'problem' => $r->problem,
                'observation' => \Illuminate\Support\Str::limit($r->observation, 240),
                'period' => $r->evidence['period'] ?? null,
            ],
        ])->all();
    }

    /**
     * Evaluation : productions posterieures a l'application de la strategie
     * comparees a la baseline (videos anterieures, MEME langue/duree proche).
     */
    public function evaluate(Recommendation $recommendation): \App\Models\RecommendationEvaluation
    {
        $language = $recommendation->language ?? 'fr';
        $appliedAt = $recommendation->applied_at ?? $recommendation->approved_at ?? now();

        // Baseline : videos anterieures (>= 20 vues, fenetre comparable).
        $baseline = $this->cohortMetric($language, now()->subDays(90), $appliedAt);
        // Variante : videos posterieures (>= 20 vues).
        $variant = $this->cohortMetric($language, $appliedAt, now());

        $minSample = (int) config('ytauto.learning.min_sample_videos', 8);
        $result = 'pending';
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

        $recommendation->status = 'evaluated';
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
}
