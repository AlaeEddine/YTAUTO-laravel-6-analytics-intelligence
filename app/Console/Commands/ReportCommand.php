<?php

namespace App\Console\Commands;

use App\Models\AnalyticsSnapshot;
use App\Models\ChannelConnection;
use App\Models\ReachMetric;
use App\Models\Recommendation;
use App\Models\RetentionPoint;
use Illuminate\Console\Command;

/**
 * l6:report - rapport de synthese chiffre (sources : mesures API + analyses
 * declarees comme calculees/simulees). Aucun chiffre invente : chaque valeur
 * provient des tables l6_* remplies par synchronisation.
 */
class ReportCommand extends Command
{
    protected $signature = 'l6:report {--days=30}';

    protected $description = 'Rapport chiffre global et par chaine (vues, watch, retention, portee, apprentissage)';

    public function handle(): int
    {
        $days = (int) $this->option('days');

        $this->table(['Indicateur', 'Valeur', 'Base'], [
            ['Snapshots stockes', (string) AnalyticsSnapshot::count(), 'measured (API)'],
            ['Points de retention', (string) RetentionPoint::count(), 'measured (API)'],
            ['Lignes de portee (impressions/CTR)', (string) ReachMetric::count(), 'measured (Reporting API)'],
            ['Recommandations (total)', (string) Recommendation::count(), 'calculated'],
            ['Approuvees', (string) Recommendation::where('status', 'approved')->count(), 'process'],
            ['Evaluees', (string) Recommendation::where('status', 'evaluated')->count(), 'process'],
        ]);

        foreach (['fr', 'ar'] as $code) {
            $videos = \App\Models\VideoRow::where('channel_code', $code)->get();
            $ids = $videos->pluck('id');
            $views = AnalyticsSnapshot::whereIn('video_id', $ids)->where('captured_on', '>=', now()->subDays($days))->sum('views');
            $minutes = AnalyticsSnapshot::whereIn('video_id', $ids)->where('captured_on', '>=', now()->subDays($days))->sum('estimated_minutes_watched');

            $this->components->twoColumnDetail("Chaine {$code}", sprintf(
                'videos=%d | vues=%s | minutes regardees=%s | connexions=%s',
                $videos->count(),
                number_format((float) $views, 0, ',', ' '),
                number_format((float) $minutes, 0, ',', ' '),
                ChannelConnection::where('channel_code', $code)->value('status') ?? 'inactive'
            ));
        }

        return self::SUCCESS;
    }
}
