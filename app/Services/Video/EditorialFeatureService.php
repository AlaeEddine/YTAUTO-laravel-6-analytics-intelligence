<?php

namespace App\Services\Video;

use App\Models\VideoRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * EditorialFeatureService — caracteristiques editoriales REELLES lues dans
 * L2 (SELECT uniquement) : hook, CTA, structure, variantes, configuration
 * editoriale. Complemente VideoUniverseService avec les elements L2 fins.
 */
class EditorialFeatureService
{
    /** Distribution des variantes/configs editoriales pour une langue. */
    public function variantDistribution(string $language, int $days = 90): array
    {
        if (! Schema::hasTable('pipeline_runs')) {
            return ['available' => false, 'reason' => 'pipeline_runs (L2) non lisible'];
        }

        $rows = DB::table('pipeline_runs')
            ->select('variant', DB::raw('COUNT(*) as n'))
            ->where('created_at', '>=', now()->subDays($days))
            ->groupBy('variant')
            ->get();

        return [
            'available' => true,
            'variants' => $rows->map(fn ($r) => ['variant' => $r->variant, 'n' => (int) $r->n])->all(),
            'basis' => 'SELECT pipeline_runs (L2)',
        ];
    }

    /** Structure editoriale moyenne des scripts d'une langue (L2). */
    public function scriptStructureProfile(string $language, int $limit = 100): array
    {
        if (! Schema::hasTable('generated_scripts')) {
            return ['available' => false];
        }

        $scripts = DB::table('generated_scripts')
            ->where('language', $language)
            ->orderByDesc('id')
            ->limit($limit)
            ->get(['body', 'estimated_duration_minutes']);

        $lengths = [];
        $durations = [];
        foreach ($scripts as $script) {
            $lengths[] = mb_strlen((string) $script->body);
            if ($script->estimated_duration_minutes !== null) {
                $durations[] = (float) $script->estimated_duration_minutes;
            }
        }

        return [
            'available' => count($lengths) > 0,
            'n_scripts' => count($lengths),
            'mean_chars' => $lengths !== [] ? round(array_sum($lengths) / count($lengths)) : null,
            'mean_estimated_minutes' => $durations !== [] ? round(array_sum($durations) / count($durations), 2) : null,
            'basis' => 'SELECT generated_scripts (L2)',
        ];
    }
}
