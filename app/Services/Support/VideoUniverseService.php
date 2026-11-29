<?php

namespace App\Services\Support;

use App\Models\VideoRow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * VideoUniverseService — univers des videos L6 : lecture L4 (SELECT) +
 * correlation des couches L1/L2/L3 pour constituer les CARACTERISTIQUES
 * (features) reellement disponibles par video. Aucune duplication massive :
 * references logiques + cache de features minimal.
 */
class VideoUniverseService
{
    /** Enregistre une video publiee L4 dans l'univers L6 (idempotent). */
    public function registerUpload(object $upload, object $channel): VideoRow
    {
        $channelCode = strtolower((string) $channel->code);
        $features = $this->collectFeatures((int) ($upload->narration_job_id ?? 0), $upload);

        $video = VideoRow::updateOrCreate(
            ['upload_id' => (int) $upload->id],
            [
                'narration_job_id' => $upload->narration_job_id ?? null,
                'channel_code' => $channelCode,
                'language' => strtolower(substr((string) ($upload->language ?? $channel->default_language ?? ''), 0, 2)),
                'youtube_video_id' => $upload->youtube_video_id ?? null,
                'title' => $upload->title ?? null,
                'thumbnail_path' => $upload->thumbnail_path_l3 ?? null,
                'published_at' => $upload->published_at ?? null,
                'duration_seconds' => $features['duration_seconds'] ?? null,
                'features' => $features,
                'first_seen_at' => now(),
            ]
        );

        return $video;
    }

    /** Caracteristiques reelles L1-L3 (script, voix, offre) — SELECT uniquement. */
    public function collectFeatures(int $narrationJobId, object $upload): array
    {
        $features = [
            'variant' => null, 'category' => null, 'hook_length_chars' => null,
            'script_length_chars' => null, 'cta_present' => null,
            'salary_disclosed' => null, 'voice' => null, 'avatar' => null,
            'tts_language' => null, 'duration_seconds' => null, 'offer_fields' => [],
        ];

        if ($narrationJobId > 0 && Schema::hasTable('narration_jobs')) {
            $narration = DB::table('narration_jobs')
                ->select(['id', 'source_ref', 'title', 'language', 'voice', 'avatar', 'text', 'meta'])
                ->where('id', $narrationJobId)
                ->first();

            if ($narration) {
                $features['voice'] = $narration->voice;
                $features['avatar'] = $narration->avatar;
                $features['tts_language'] = $narration->language;

                $meta = json_decode((string) ($narration->meta ?? 'null'), true) ?: [];
                $features['duration_seconds'] = $meta['duration_seconds'] ?? $meta['audio_duration'] ?? null;
                $features['narration_title'] = $narration->title;
            }
        }

        // Pipeline L2 : variante, configuration editoriale, script genere.
        $run = $this->findPipelineRun($narrationJobId);
        if ($run) {
            $features['variant'] = $run->variant ?? null;
            $features['category'] = $run->category ?? null;
            $features['pipeline_run_id'] = (int) $run->id;
        }

        $script = $this->findGeneratedScript((int) ($run->id ?? 0));
        if ($script) {
            $body = (string) $script->body;
            $features['script_length_chars'] = mb_strlen($body);
            $features['hook_length_chars'] = mb_strlen($this->firstSentence($body));
            $features['cta_present'] = $this->hasCta($body);
            $features['estimated_duration_minutes'] = $script->estimated_duration_minutes ?? null;
        }

        // Offre L1 : via le run (snapshot) ou la selection journaliere.
        $offer = $this->resolveOffer($run, $upload);
        if ($offer !== null) {
            $features['offer_fields'] = $offer;
            $features['salary_disclosed'] = ($offer['salary_min'] ?? null) !== null || ($offer['salary_max'] ?? null) !== null;
        }

        return $features;
    }

    private function findPipelineRun(int $narrationJobId): ?object
    {
        if ($narrationJobId <= 0 || ! Schema::hasTable('pipeline_runs')) {
            return null;
        }

        $narration = Schema::hasTable('narration_jobs')
            ? DB::table('narration_jobs')->where('id', $narrationJobId)->value('source_ref')
            : null;

        if ($narration && preg_match('/(\d+)\s*$/', (string) $narration, $m)) {
            $run = DB::table('pipeline_runs')
                ->select(['id', 'source_id', 'source_table', 'variant', 'category', 'source_snapshot'])
                ->where('id', (int) $m[1])
                ->first();
            if ($run) {
                return $run;
            }
        }

        if ($narration) {
            return DB::table('pipeline_runs')
                ->select(['id', 'source_id', 'source_table', 'variant', 'category', 'source_snapshot'])
                ->where('source_id', (string) $narration)
                ->orderByDesc('id')
                ->first();
        }

        return null;
    }

    private function findGeneratedScript(int $runId): ?object
    {
        if ($runId <= 0 || ! Schema::hasTable('generated_scripts')) {
            return null;
        }

        return DB::table('generated_scripts')
            ->select(['id', 'run_id', 'language', 'title', 'body', 'estimated_duration_minutes'])
            ->where('run_id', $runId)
            ->orderByDesc('id')
            ->first();
    }

    private function resolveOffer(?object $run, object $upload): ?array
    {
        // 1) Snapshot source du run L2 (l'offre telle que L2 l'a vue).
        if ($run && ! empty($run->source_snapshot)) {
            $snapshot = json_decode((string) $run->source_snapshot, true);
            if (is_array($snapshot)) {
                return array_intersect_key($snapshot, array_flip([
                    'title', 'company', 'location', 'contract_type', 'experience',
                    'salary_min', 'salary_max', 'salary_currency', 'category',
                ]));
            }
        }

        // 2) Selection journaliere L4 (offer_id -> job_offers).
        if (Schema::hasTable('l4_daily_selections') && Schema::hasTable('job_offers')) {
            $date = substr((string) ($upload->published_at ?? ''), 0, 10);
            if ($date !== '') {
                $selection = DB::table('l4_daily_selections')
                    ->where('selection_date', $date)
                    ->where('status', 'consumed')
                    ->first();
                if ($selection) {
                    $offer = DB::table('job_offers')
                        ->select(['title', 'company', 'location', 'contract_type', 'experience', 'salary_min', 'salary_max'])
                        ->where('id', (int) $selection->offer_id)
                        ->first();
                    if ($offer) {
                        return (array) $offer;
                    }
                }
            }
        }

        return null;
    }

    private function firstSentence(string $body): string
    {
        if (preg_match('/^(.{20,240}?[.!?])/su', trim($body), $m)) {
            return $m[1];
        }
        return mb_substr(trim($body), 0, 120);
    }

    private function hasCta(string $body): ?bool
    {
        $patterns = '/(abonnez[- ]vous|subscribe|اشترك|تابعنا|commentez|laissez un commentaire|partagez|share)/iu';
        return preg_match($patterns, $body) === 1 ? true : (mb_strlen($body) > 0 ? false : null);
    }
}
