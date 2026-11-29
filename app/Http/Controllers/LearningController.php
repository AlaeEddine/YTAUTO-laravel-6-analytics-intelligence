<?php

namespace App\Http\Controllers;

use App\Models\Experiment;
use App\Models\LearningObservation;
use App\Models\Recommendation;
use App\Services\Learning\RecommendationService;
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

    public function evaluate(int $recommendationId)
    {
        $recommendation = Recommendation::findOrFail($recommendationId);
        $evaluation = app(RecommendationService::class)->evaluate($recommendation);
        return back()->with('status', 'Évaluation : '.$evaluation->result.'.');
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
        $data = app(RecommendationService::class)->exportStrategies(
            $request->query('language'),
            $request->query('status', 'approved')
        );

        return response()->json([
            'contract' => 'ytautomation.l6.strategies/v1',
            'generated_at' => now()->toIso8601String(),
            'count' => count($data),
            'strategies' => $data,
        ]);
    }
}
