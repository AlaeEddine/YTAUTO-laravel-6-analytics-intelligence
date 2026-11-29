<?php

namespace App\Services\Analytics;

use App\Models\RetentionPoint;
use App\Models\VideoRow;
use Illuminate\Support\Collection;

/**
 * RetentionAnalysisService — analyse deterministe des courbes de retention
 * (§7.8) : chutes initiales, points de forte baisse, sections performantes,
 * correlation avec la timeline L3/L2 LORSQUE les timestamps existent
 * (jamais inventes : absence = absence declaree).
 */
class RetentionAnalysisService
{
    /**
     * @return array{
     *   initial_retention: ?float, first_minute_drop: ?float,
     *   biggest_drop: ?array{bucket:int, from:float, to:float, delta:float},
     *   final_retention: ?float, mean_ratio: ?float,
     *   sections: array<int, array{label:string, mean:float}>,
     *   warnings: string[]
     * }
     */
    public function analyze(VideoRow $video): array
    {
        $points = $video->retentionPoints()
            ->orderBy('elapsed_ratio_bucket')
            ->get()
            ->filter(fn (RetentionPoint $p) => $p->audience_watch_ratio !== null);

        $result = [
            'initial_retention' => null, 'first_minute_drop' => null,
            'biggest_drop' => null, 'final_retention' => null, 'mean_ratio' => null,
            'sections' => [], 'warnings' => [],
        ];

        if ($points->isEmpty() || $points->count() < 10) {
            $result['warnings'][] = 'Courbe de retention insuffisante ('.$points->count().' points) : analyse non produite (pas de conclusion sans donnees).';
            return $result;
        }

        $values = $points->pluck('audience_watch_ratio')->values();
        $buckets = $points->pluck('elapsed_ratio_bucket')->values();

        $result['initial_retention'] = (float) $values[0];
        $result['final_retention'] = (float) $values->last();
        $result['mean_ratio'] = (float) $values->avg();

        // Chute initiale (premier ~5% de la video : buckets 1..5).
        $firstWindow = $values->slice(0, min(5, $values->count()));
        if ($firstWindow->count() >= 2) {
            $result['first_minute_drop'] = (float) $firstWindow->first() - (float) $firstWindow->last();
        }

        // Plus forte chute consecutive.
        $biggest = ['bucket' => 0, 'from' => 0.0, 'to' => 0.0, 'delta' => 0.0];
        for ($i = 1; $i < $values->count(); $i++) {
            $delta = (float) $values[$i - 1] - (float) $values[$i];
            if ($delta > $biggest['delta']) {
                $biggest = [
                    'bucket' => (int) $buckets[$i],
                    'from' => (float) $values[$i - 1],
                    'to' => (float) $values[$i],
                    'delta' => $delta,
                ];
            }
        }
        $result['biggest_drop'] = $biggest['delta'] > 0 ? $biggest : null;

        // Sections (5 tranches egales de la video, libelles factuels).
        $chunkCount = 5;
        $perChunk = (int) floor($values->count() / $chunkCount);
        for ($c = 0; $c < $chunkCount; $c++) {
            $slice = $values->slice($c * $perChunk, $perChunk);
            $result['sections'][] = [
                'label' => sprintf('Tranche %d (%d-%d%% de la video)', $c + 1, $c * 20, $c * 20 + 20),
                'mean' => (float) $slice->avg(),
            ];
        }

        // Correlation avec la timeline L3 LORSQUE disponible (meta L3 reel).
        $timeline = $this->l3Timeline($video);
        if ($timeline !== null && $biggest['delta'] > 0.04) {
            $position = $biggest['bucket'] / 100;
            $matched = $this->matchTimelineSection($timeline, $position);
            if ($matched !== null) {
                $result['biggest_drop']['l3_section'] = $matched;
            }
        } elseif ($timeline === null) {
            $result['warnings'][] = 'Timeline L3 non disponible pour cette video : correlation section/chute non produite.';
        }

        return $result;
    }

    /** Timeline L3 si le meta de narration_jobs la contient (structure libre). */
    private function l3Timeline(VideoRow $video): ?array
    {
        if (empty($video->narration_job_id)) {
            return null;
        }
        $meta = \Illuminate\Support\Facades\DB::table('narration_jobs')
            ->where('id', (int) $video->narration_job_id)
            ->value('meta');
        $decoded = json_decode((string) ($meta ?? 'null'), true);
        if (! is_array($decoded)) {
            return null;
        }
        // Formats acceptes : timeline | sections | narration_sections
        foreach (['timeline', 'sections', 'narration_sections'] as $key) {
            if (isset($decoded[$key]) && is_array($decoded[$key]) && $decoded[$key] !== []) {
                return $decoded[$key];
            }
        }
        return null;
    }

    /** Positionne une chute (0..1) sur la section timeline la plus proche. */
    private function matchTimelineSection(array $timeline, float $position): ?array
    {
        $duration = $video = null;
        foreach ($timeline as $entry) {
            $start = (float) ($entry['start'] ?? $entry['offset'] ?? $entry['from'] ?? 0);
            $end = (float) ($entry['end'] ?? $entry['duration'] ?? 0) + $start;
            $label = (string) ($entry['label'] ?? $entry['section'] ?? $entry['name'] ?? 'section');
            $items[] = ['label' => $label, 'start' => $start, 'end' => $end];
        }
        if (empty($items)) {
            return null;
        }

        $maxEnd = max(array_map(fn ($i) => $i['end'], $items));
        if ($maxEnd <= 0) {
            return null;
        }
        $target = $position * $maxEnd;
        foreach ($items as $item) {
            if ($target >= $item['start'] && $target <= $item['end']) {
                return ['label' => $item['label'], 'approx_at_seconds' => round($target, 1)];
            }
        }
        return null;
    }
}
