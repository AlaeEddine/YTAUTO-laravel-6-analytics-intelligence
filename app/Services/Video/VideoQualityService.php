<?php

namespace App\Services\Video;

use App\Models\VideoAnalysis;
use App\Models\VideoRow;
use Illuminate\Support\Facades\Log;

/**
 * VideoQualityService — §7.7 : qualite technique + editoriale.
 *
 *  - Technique : ffprobe OPTIONNEL (binaire detecte ; sans ffprobe =>
 *    champs declares indisponibles, jamais inventes).
 *  - Editoriale : caracteristiques REELLES des scripts L2 (via VideoUniverseService
 *    / l6_videos.features) : hook, longueur, CTA, salaire presente.
 */
class VideoQualityService
{
    public function analyze(VideoRow $video): ?VideoAnalysis
    {
        $technical = $this->technicalAnalysis($video);
        $editorial = $this->editorialAnalysis($video);

        if ($technical === null && $editorial === null) {
            return null;
        }

        $score = [
            'editorial' => $this->editorialScore($editorial ?? []),
            'technical' => $technical !== null ? $this->technicalScore($technical) : null,
            'basis' => 'calculated (characteristiques reelles L2/L3 + ffprobe optionnel)',
            'version' => config('ytauto.learning.score_version', '1.0'),
        ];

        return VideoAnalysis::updateOrCreate(
            ['video_id' => $video->id],
            [
                'technical' => $technical,
                'editorial' => $editorial,
                'score' => $score,
                'analyzer_version' => '1.0',
                'analyzed_at' => now(),
            ]
        );
    }

    // ---------------------------------------------------------- technique --

    private function technicalAnalysis(VideoRow $video): ?array
    {
        // Le chemin video L3 n'est pas stocke dans l6_videos (economy) :
        // lecture SELECT de l4_uploads pour video_path_l3.
        $videoPath = \Illuminate\Support\Facades\DB::table('l4_uploads')
            ->where('id', $video->upload_id)
            ->value('video_path_l3');

        if (! $videoPath || ! is_file($videoPath)) {
            return ['available' => false, 'reason' => 'fichier video L3 introuvable : analyse technique non produite'];
        }

        $ffprobe = (string) config('ytauto.thumbnails.ffprobe_binary');
        if ($ffprobe === '') {
            return ['available' => false, 'reason' => 'ffprobe non configure (L6_FFPROBE_BINARY)'];
        }

        $output = @shell_exec($ffprobe.' -v quiet -print_format json -show_format -show_streams '.escapeshellarg($videoPath).' 2>&1');
        $decoded = json_decode((string) $output, true);
        if (! is_array($decoded)) {
            return ['available' => false, 'reason' => 'sortie ffprobe illisible'];
        }

        $videoStream = collect($decoded['streams'] ?? [])->firstWhere('codec_type', 'video');
        $audioStream = collect($decoded['streams'] ?? [])->firstWhere('codec_type', 'audio');
        $format = $decoded['format'] ?? [];

        return [
            'available' => true,
            'resolution' => isset($videoStream['width']) ? $videoStream['width'].'x'.$videoStream['height'] : null,
            'codec' => $videoStream['codec_name'] ?? null,
            'bit_rate' => $format['bit_rate'] ?? null,
            'duration_seconds' => $format['duration'] ?? null,
            'audio_codec' => $audioStream['codec_name'] ?? null,
            'audio_sample_rate' => $audioStream['sample_rate'] ?? null,
            'fps' => $videoStream['r_frame_rate'] ?? null,
        ];
    }

    // ---------------------------------------------------------- editoriale --

    private function editorialAnalysis(VideoRow $video): ?array
    {
        $features = $video->features ?? [];
        if (empty($features)) {
            return null;
        }

        return [
            'available' => true,
            'script_length_chars' => $features['script_length_chars'] ?? null,
            'hook_length_chars' => $features['hook_length_chars'] ?? null,
            'cta_present' => $features['cta_present'] ?? null,
            'salary_disclosed' => $features['salary_disclosed'] ?? null,
            'variant' => $features['variant'] ?? null,
            'duration_seconds' => $features['duration_seconds'] ?? null,
            'voice' => $features['voice'] ?? null,
            'basis' => 'caracteristiques reelles lues dans L2/L3 (SELECT)',
        ];
    }

    private function editorialScore(array $editorial): array
    {
        $hook = (int) ($editorial['hook_length_chars'] ?? 0);
        $script = (int) ($editorial['script_length_chars'] ?? 0);

        // Facteurs documentes (pondérations exposees, versionnees) :
        $factors = [
            'hook_short' => $hook > 0 && $hook <= 140 ? 1 : ($hook > 0 ? 0.4 : null),
            'script_reasonable' => $script > 0 ? ($script < 1200 ? 1 : ($script < 2000 ? 0.6 : 0.3)) : null,
            'cta_present' => ($editorial['cta_present'] ?? null) === true ? 1 : null,
        ];
        $active = array_filter($factors, fn ($v) => $v !== null);
        $value = count($active) > 0 ? round(100 * array_sum($active) / count($active), 1) : null;

        return [
            'value' => $value,
            'factors' => $factors,
            'weights' => 'uniforme (1.0 par facteur actif)',
            'basis' => 'calculated',
        ];
    }

    private function technicalScore(array $technical): array
    {
        if (($technical['available'] ?? false) !== true) {
            return ['value' => null, 'reason' => $technical['reason'] ?? 'indisponible'];
        }

        $factors = [];
        $resolution = (string) ($technical['resolution'] ?? '');
        $factors['resolution'] = match (true) {
            str_starts_with($resolution, '1920') || str_starts_with($resolution, '1280') => 1,
            $resolution !== '' => 0.6,
            default => null,
        };

        $active = array_filter($factors, fn ($v) => $v !== null);
        return [
            'value' => count($active) > 0 ? round(100 * array_sum($active) / count($active), 1) : null,
            'factors' => $factors,
            'basis' => 'calculated (ffprobe local)',
        ];
    }
}
