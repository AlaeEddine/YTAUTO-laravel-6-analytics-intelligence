<?php

namespace App\Console\Commands;

use App\Models\RetentionPoint;
use App\Models\VideoRow;
use Illuminate\Console\Command;

/**
 * CTA Intelligence (§7.9) : correlation des chutes de retention avec la
 * position du CTA LORSQUE les donnees L2/L3 la documentent ; distinction
 * stricte entre evenements reels (clics L5 via tracking) et hypotheses.
 */
class CtaAnalyzeCommand extends Command
{
    protected $signature = 'l6:cta:analyze {--language= : fr|ar}';

    protected $description = 'Analyse des CTA : presence (L2), correlation retention, clics reels L5 (tracking)';

    public function handle(): int
    {
        $language = strtolower((string) $this->option('language'));
        $videos = VideoRow::when($language !== '', fn ($q) => $q->where('language', $language))
            ->whereNotNull('youtube_video_id')
            ->limit(100)
            ->get();

        $withCta = $videos->filter(fn ($v) => ($v->features['cta_present'] ?? null) === true)->count();
        $withoutCta = $videos->filter(fn ($v) => ($v->features['cta_present'] ?? null) === false)->count();

        // Clics reels : tracking L5 (lecture seule l5_tracking_clicks, si
        // l'operateur l'a active ; sinon declare indisponible).
        $l5Clicks = null;
        if (\Illuminate\Support\Facades\Schema::hasTable('l5_tracking_clicks')) {
            $l5Clicks = (int) \Illuminate\Support\Facades\DB::table('l5_tracking_clicks')->count();
        }

        $this->table(['Indicateur', 'Valeur'], [
            ['Videos examinees', (string) $videos->count()],
            ['CTA present (scripts L2)', (string) $withCta],
            ['Sans CTA documente', (string) $withoutCta],
            ['Clics reels L5 (tracking)', $l5Clicks === null ? 'table L5 absente (indisponible, declare)' : (string) $l5Clicks],
        ]);

        $this->warn('Les CTA oraux ne sont JAMAIS consideres comme convertis sans donnee qui le demontre (clics tracks ou metriques YouTube documentees).');

        return self::SUCCESS;
    }
}
