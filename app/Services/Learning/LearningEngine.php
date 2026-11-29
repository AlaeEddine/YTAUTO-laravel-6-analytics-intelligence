<?php

namespace App\Services\Learning;

use App\Models\AnalyticsSnapshot;
use App\Models\LearningObservation;
use App\Models\ReachMetric;
use App\Models\VideoRow;
use Illuminate\Support\Collection;

/**
 * LearningEngine — §8.2 : calculs DETERMINISTES uniquement (jamais un LLM
 * qui "imagine des conseils"). Statistiques descriptives, comparaisons de
 * cohortes avec tailles d'echantillon, correlation (Pearson), detection
 * d'anomalies simples. "Donnees insuffisantes" est un RESULTAT valide.
 */
class LearningEngine
{
    /**
     * Cycle complet pour une langue (segmentation obligatoire FR vs AR) :
     * observe -> stocke des observations avec evidence et echantillons.
     */
    public function runCycle(string $language): array
    {
        $videos = VideoRow::where('language', $language)
            ->where('published_at', '>=', now()->subDays(90))
            ->get();

        $observations = [];

        // O1 : hook court vs long (correlation retention initiale).
        $observations[] = $this->observeHookVsRetention($videos, $language);

        // O2 : duree de script vs minutes regardees.
        $observations[] = $this->observeScriptLengthVsWatch($videos, $language);

        // O3 : salaire presente vs engagement.
        $observations[] = $this->observeSalaryVsEngagement($videos, $language);

        // O4 : contraste miniature vs CTR (si rapports reach disponibles).
        $observations[] = $this->observeThumbnailContrastVsCtr($videos, $language);

        $stored = 0;
        foreach ($observations as $observation) {
            if ($observation === null) {
                continue;
            }
            LearningObservation::create($observation);
            $stored++;
        }

        return ['language' => $language, 'videos_examined' => $videos->count(), 'observations_stored' => $stored];
    }

    // ------------------------------------------------------------ O1 -------

    private function observeHookVsRetention(Collection $videos, string $language): ?array
    {
        $data = [];
        foreach ($videos as $video) {
            $snapshot = $video->snapshots()->latest('captured_on')->first();
            if (! $snapshot || $snapshot->views === null || $snapshot->views < 10) {
                continue;
            }
            $hook = (int) ($video->features['hook_length_chars'] ?? -1);
            if ($hook < 0) {
                continue;
            }
            $points = $video->retentionPoints()->orderBy('elapsed_ratio_bucket')->get();
            $initial = $points->first(fn ($p) => $p->audience_watch_ratio !== null);
            if (! $initial) {
                continue;
            }
            $data[] = ['hook' => $hook, 'initial_retention' => (float) $initial->audience_watch_ratio, 'video_id' => $video->id];
        }

        return $this->buildObservation(
            'correlation',
            $language,
            'hook_duration',
            $data,
            'Correlation entre la longueur du hook (premiere phrase du script L2) et la retention initiale observee.',
            fn ($rows) => $this->pearson(array_column($rows, 'hook'), array_column($rows, 'initial_retention'))
        );
    }

    // ------------------------------------------------------------ O2 -------

    private function observeScriptLengthVsWatch(Collection $videos, string $language): ?array
    {
        $data = [];
        foreach ($videos as $video) {
            $snapshot = $video->snapshots()->latest('captured_on')->first();
            $scriptLength = (int) ($video->features['script_length_chars'] ?? -1);
            if ($scriptLength < 0 || ! $snapshot || $snapshot->views === null || $snapshot->views < 10) {
                continue;
            }
            $data[] = [
                'script_length' => $scriptLength,
                'watch_ratio' => $snapshot->average_view_percentage !== null ? (float) $snapshot->average_view_percentage : null,
                'video_id' => $video->id,
            ];
        }
        $data = array_values(array_filter($data, fn ($r) => $r['watch_ratio'] !== null));

        return $this->buildObservation(
            'correlation',
            $language,
            'script_length',
            $data,
            'Correlation entre la longueur du script (L2) et le pourcentage moyen regarde (Analytics API).',
            fn ($rows) => $this->pearson(array_column($rows, 'script_length'), array_column($rows, 'watch_ratio'))
        );
    }

    // ------------------------------------------------------------ O3 -------

    private function observeSalaryVsEngagement(Collection $videos, string $language): ?array
    {
        $with = [];
        $without = [];
        foreach ($videos as $video) {
            $snapshot = $video->snapshots()->latest('captured_on')->first();
            if (! $snapshot || $snapshot->views === null || $snapshot->views < 10) {
                continue;
            }
            $entry = [
                'video_id' => $video->id,
                'engagement' => $snapshot->views > 0
                    ? (($snapshot->likes ?? 0) + ($snapshot->comments ?? 0) + ($snapshot->shares ?? 0)) / $snapshot->views
                    : null,
            ];
            if ($entry['engagement'] === null) {
                continue;
            }
            if (($video->features['salary_disclosed'] ?? null) === true) {
                $with[] = $entry;
            } elseif (($video->features['salary_disclosed'] ?? null) === false) {
                $without[] = $entry;
            }
        }

        if (count($with) < 3 || count($without) < 3) {
            return $this->insufficient($language, 'salary_disclosed', 'Comparaison salaire presente/absent : echantillons insuffisants.');
        }

        $meanWith = $this->mean(array_column($with, 'engagement'));
        $meanWithout = $this->mean(array_column($without, 'engagement'));

        return [
            'kind' => 'pattern',
            'language' => $language,
            'topic' => 'salary_disclosed',
            'description' => 'Engagement moyen compare des videos avec/sans salaire presente.',
            'data' => [
                'mean_engagement_with_salary' => round($meanWith, 5),
                'mean_engagement_without_salary' => round($meanWithout, 5),
                'n_with' => count($with),
                'n_without' => count($without),
                'difference_ratio' => $meanWithout > 0 ? round($meanWith / $meanWithout, 3) : null,
            ],
            'sample_size' => count($with) + count($without),
            'confidence' => $this->cohenConfidence($meanWith, $meanWithout, count($with), count($without)),
            'observed_at' => now(),
        ];
    }

    // ------------------------------------------------------------ O4 -------

    private function observeThumbnailContrastVsCtr(Collection $videos, string $language): ?array
    {
        $data = [];
        foreach ($videos as $video) {
            $reach = ReachMetric::where('youtube_video_id', $video->youtube_video_id)
                ->orderByDesc('captured_on')
                ->first();
            $analysis = \App\Models\ThumbnailAnalysis::where('video_id', $video->id)->first();
            if (! $reach || ! $reach->thumbnail_impressions_ctr || ! $analysis) {
                continue;
            }
            $contrast = (float) ($analysis->metrics['contrast_rms'] ?? 0);
            if ($contrast <= 0) {
                continue;
            }
            $data[] = [
                'contrast' => $contrast,
                'ctr' => (float) $reach->thumbnail_impressions_ctr,
                'impressions' => (int) ($reach->thumbnail_impressions ?? 0),
                'video_id' => $video->id,
            ];
        }

        return $this->buildObservation(
            'correlation',
            $language,
            'thumbnail_contrast',
            $data,
            'Correlation entre le contraste mesuré des miniatures (analyse locale) et le CTR reel des impressions (rapports reach).',
            fn ($rows) => $this->pearson(array_column($rows, 'contrast'), array_column($rows, 'ctr'))
        );
    }

    // ------------------------------------------------------------ helpers --

    private function buildObservation(string $kind, string $language, string $topic, array $data, string $description, ?callable $correlationFn): ?array
    {
        $minSample = (int) config('ytauto.learning.min_sample_videos', 8);
        if (count($data) < $minSample) {
            return $this->insufficient($language, $topic, "{$description} Echantillon : ".count($data)." videos (< {$minSample}).");
        }

        $r = $correlationFn !== null ? $correlationFn($data) : null;
        // Corrélation : CAUSALITE JAMAIS AFFIRMEE (correlation n'est pas cause).
        $confidence = abs((float) $r) > 0.3 ? min(0.9, abs((float) $r)) : 0.3;

        return [
            'kind' => $kind,
            'language' => $language,
            'topic' => $topic,
            'description' => $description.' Correlation de Pearson r = '.round((float) $r, 3).' (correlation statistique, PAS une causalite).',
            'data' => [
                'pearson_r' => round((float) $r, 4),
                'n' => count($data),
                'sample' => array_slice($data, 0, 5),
            ],
            'sample_size' => count($data),
            'confidence' => round($confidence, 2),
            'observed_at' => now(),
        ];
    }

    private function insufficient(string $language, string $topic, string $reason): array
    {
        // "Donnees insuffisantes pour conclure" = observation honnete (§8.3).
        return [
            'kind' => 'anomaly',
            'language' => $language,
            'topic' => $topic,
            'description' => 'Donnees insuffisantes pour conclure : '.$reason,
            'data' => ['conclusion' => 'insufficient_data'],
            'sample_size' => 0,
            'confidence' => 0,
            'observed_at' => now(),
        ];
    }

    private function pearson(array $xs, array $ys): float
    {
        $n = count($xs);
        if ($n < 3 || $n !== count($ys)) {
            return 0.0;
        }
        $mx = $this->mean($xs);
        $my = $this->mean($ys);
        $num = 0;
        $dx = 0;
        $dy = 0;
        for ($i = 0; $i < $n; $i++) {
            $a = $xs[$i] - $mx;
            $b = $ys[$i] - $my;
            $num += $a * $b;
            $dx += $a ** 2;
            $dy += $b ** 2;
        }
        $den = sqrt($dx) * sqrt($dy);
        return $den > 0 ? $num / $den : 0.0;
    }

    private function mean(array $values): float
    {
        return count($values) > 0 ? array_sum($values) / count($values) : 0.0;
    }

    private function cohenConfidence(float $m1, float $m2, int $n1, int $n2): float
    {
        // d de Cohen simplifie ; confiance plafonnee par la taille d'echantillon.
        $pooled = ($m1 + $m2) / 2;
        if ($pooled == 0) {
            return 0.0;
        }
        $d = abs($m1 - $m2) / $pooled;
        $n = min($n1, $n2);
        return round(min(0.95, $d * sqrt($n / 8)), 2);
    }
}
