<?php

namespace App\Console\Commands;

use App\Models\AnalyticsSnapshot;
use App\Models\VideoRow;
use Illuminate\Console\Command;

/**
 * Cohortes comparables (§7.11) : groupes homogenes (langue, duree proche,
 * fenetre temporelle) — jamais de comparaison FR vs AR directe.
 */
class CohortsBuildCommand extends Command
{
    protected $signature = 'l6:cohorts:build {--language=fr} {--days=90}';

    protected $description = 'Construit les cohortes comparables par langue/duree/fenetre (base des comparaisons)';

    public function handle(): int
    {
        $language = strtolower((string) $this->option('language')) ?: 'fr';
        $days = (int) $this->option('days');

        $videos = VideoRow::where('language', $language)
            ->where('published_at', '>=', now()->subDays($days))
            ->get();

        $cohorts = [];
        foreach ($videos as $video) {
            $snapshot = $video->snapshots()->latest('captured_on')->first();
            if (! $snapshot || $snapshot->views < 20) {
                continue; // echantillons trop petits exclus des cohortes
            }
            $duration = (int) ($video->features['duration_seconds'] ?? 0);
            $bucket = match (true) {
                $duration > 0 && $duration <= 75 => 'tres_courte_<=75s',
                $duration > 75 && $duration <= 120 => 'courte_75_120s',
                $duration > 120 && $duration <= 240 => 'moyenne_120_240s',
                $duration > 240 => 'longue_>240s',
                default => 'duree_inconnue',
            };
            $cohorts[$bucket][] = [
                'video_id' => $video->id,
                'views' => (int) $snapshot->views,
                'avg_pct' => $snapshot->average_view_percentage,
            ];
        }

        $rows = [];
        foreach ($cohorts as $bucket => $items) {
            $pcts = array_filter(array_column($items, 'avg_pct'));
            $rows[] = [
                $bucket,
                count($items),
                $pcts !== [] ? round(array_sum($pcts) / count($pcts), 2).' %' : 'n/a',
                array_sum(array_column($items, 'views')),
            ];
        }

        $this->table(['Cohorte (duree)', 'Videos', 'AvgView% moyen', 'Vues totales'], $rows);
        $this->info('Segmentation : langue='.$language.', fenetre='.$days.'j, exclusion < 20 vues.');
        return self::SUCCESS;
    }
}
