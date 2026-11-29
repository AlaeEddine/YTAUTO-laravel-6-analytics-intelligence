<?php

namespace App\Http\Controllers;

use App\Models\Experiment;
use App\Models\LearningObservation;
use App\Models\Recommendation;
use App\Services\Learning\RecommendationService;
use App\Services\Learning\StrategyFeedbackService;
use App\Services\Support\ContractSigner;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/** Learning Center (§11.6) + Experiment Center (§11.7). */
class LearningController extends Controller
{
    public function index()
    {
        return view('l6.pages.learning', [
            'observations' => LearningObservation::orderByDesc('id')->limit(80)->get(),
            'recommendations' => Recommendation::orderByDesc('id')->limit(50)->get(),
            'experiments' => Experiment::orderByDesc('id')->limit(30)->get(),
        ]);
    }

    public function approve(int $recommendationId)
    {
        app(RecommendationService::class)->approve($recommendationId);
        return back()->with('status', 'Recommandation approuvée (version conservée, évaluation programmée).');
    }

    public function reject(int $recommendationId)
    {
        app(RecommendationService::class)->reject($recommendationId);
        return back()->with('status', 'Recommandation rejetée.');
    }

    public function apply(int $recommendationId)
    {
        try {
            $result = app(RecommendationService::class)->apply($recommendationId, auth()->user()?->email ?? 'operator');
            return back()->with('status', $result['applied']
                ? 'Stratégie appliquée en L6 et prête pour export pull vers L2 (aucune écriture externe).'
                : 'Stratégie déjà appliquée (audit conservé).');
        } catch (\RuntimeException $e) {
            return back()->with('status', $e->getMessage());
        }
    }

    public function rollback(int $recommendationId)
    {
        try {
            app(RecommendationService::class)->rollback($recommendationId, auth()->user()?->email ?? 'operator');
            return back()->with('status', 'Stratégie retirée du contrat (rollback L6 audité, aucune écriture externe).');
        } catch (\RuntimeException $e) {
            return back()->with('status', $e->getMessage());
        }
    }

    public function evaluate(int $recommendationId)
    {
        $recommendation = Recommendation::findOrFail($recommendationId);
        try {
            $evaluation = app(RecommendationService::class)->evaluate($recommendation);
            return back()->with('status', 'Évaluation : '.$evaluation->result.'.');
        } catch (\RuntimeException $e) {
            return back()->with('status', $e->getMessage());
        }
    }

    public function storeExperiment(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:190'],
            'language' => ['nullable', 'in:fr,ar'],
            'hypothesis' => ['required', 'string', 'max:2000'],
            'baseline_desc' => ['nullable', 'string', 'max:190'],
            'variant_desc' => ['nullable', 'string', 'max:190'],
            'min_sample' => ['required', 'integer', 'min:2', 'max:500'],
            'primary_metric' => ['nullable', 'string', 'max:64'],
        ]);

        Experiment::create($validated + ['conclusion' => 'running', 'starts_on' => now()->toDateString()]);

        return back()->with('status', 'Expérience déclarée (baseline vs variante, échantillon minimal enregistré).');
    }

    /**
     * CONTRAT D'EXPORT vers L2/L3 (§8.5) : JSON versionne, lecture seule.
     * L2/L3 consomment ; L6 n'ecrit JAMAIS dans leurs tables.
     */
    public function apiStrategies(Request $request)
    {
        try {
            $data = app(RecommendationService::class)->exportStrategies(
                $request->query('language'),
                $request->query('status') // null => approved + applied (jamais draft)
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'allowed_statuses' => ['approved', 'applied'],
            ], 422);
        }

        $response = response()->json([
            'contract' => RecommendationService::CONTRACT_VERSION,
            'generated_at' => now()->toIso8601String(),
            'count' => count($data),
            'strategies' => $data,
        ]);

        // Ajout purement additif : le corps JSON reste strictement identique.
        $secret = (string) config('ytauto.integration.export_secret', '');
        if ($secret !== '') {
            $signature = app(ContractSigner::class)->sign(
                (string) $response->getContent(),
                $secret
            );
            $response->headers->set(ContractSigner::TIMESTAMP_HEADER, $signature['timestamp']);
            $response->headers->set(ContractSigner::SIGNATURE_HEADER, $signature['signature']);
        }

        return $response;
    }

    /**
     * Retour L2 -> L6 (ADDITIF). Journalise ce que L2 a fait d'une
     * recommandation, sans jamais modifier son statut metier ni ecrire
     * hors du prefixe l6_.
     */
    public function apiStrategiesFeedback(Request $request)
    {
        if (! config('ytauto.integration.feedback.enabled')) {
            return response()->json([
                'error' => 'Retour L2 desactive (L6_FEEDBACK_ENABLED=false).',
            ], 403);
        }

        $body = (string) $request->getContent();
        $maxBytes = 1024 * (int) config('ytauto.integration.feedback.max_body_kb', 128);
        if (strlen($body) > $maxBytes) {
            return response()->json(['error' => 'Corps de retour trop volumineux.'], 413);
        }

        $secret = (string) config('ytauto.integration.feedback.secret', '');
        $required = (bool) config('ytauto.integration.feedback.require_signature', true) || $secret !== '';
        if ($required) {
            if ($secret === '') {
                return response()->json(['error' => 'Signature L2 requise mais secret non configure.'], 401);
            }

            try {
                app(ContractSigner::class)->verify(
                    [
                        ContractSigner::TIMESTAMP_HEADER => $request->header(ContractSigner::TIMESTAMP_HEADER),
                        ContractSigner::SIGNATURE_HEADER => $request->header(ContractSigner::SIGNATURE_HEADER),
                    ],
                    $body,
                    $secret,
                    (int) config('ytauto.integration.feedback.timestamp_ttl_seconds', 300)
                );
            } catch (\InvalidArgumentException $e) {
                return response()->json(['error' => $e->getMessage()], 401);
            }
        }

        $input = json_decode($body, true);
        if (! is_array($input)) {
            return response()->json(['error' => 'Corps JSON invalide.'], 422);
        }

        try {
            $result = app(StrategyFeedbackService::class)->record($input);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'contract' => RecommendationService::CONTRACT_VERSION,
            'created' => $result['created'],
            'event_key' => $result['event_key'],
            'recommendation_id' => $result['recommendation_id'],
            'l6_status' => $result['l6_status'],
        ], $result['created'] ? 201 : 200);
    }
}
