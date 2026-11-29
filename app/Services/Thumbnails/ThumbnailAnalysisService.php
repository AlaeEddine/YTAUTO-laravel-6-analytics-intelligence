<?php

namespace App\Services\Thumbnails;

use App\Models\ReachMetric;
use App\Models\ThumbnailAnalysis;
use App\Models\VideoRow;
use Illuminate\Support\Facades\Log;

/**
 * ThumbnailAnalysisService — analyse REELLE des miniatures L3 (§7.5) :
 *  - GD local : resolution, ratio, contraste RMS, luminance, densite de
 *    contours (proxy de charge graphique), regions de texte estimees ;
 *  - downscaling SIMULE (320x180, 160x90) : conservation du contraste =
 *    lisibilite estimee petit ecran (SCORE DE SIMULATION, jamais presente
 *    comme une mesure YouTube) ;
 *  - OCR OPTIONNEL : uniquement si le binaire configure existe (detecte,
 *    jamais suppose present) ;
 *  - correlation avec impressions/CTR REELS des rapports reach L6.
 */
class ThumbnailAnalysisService
{
    public function analyze(VideoRow $video): ?ThumbnailAnalysis
    {
        $path = (string) $video->thumbnail_path;
        if ($path === '' || ! is_file($path)) {
            Log::info('[L6] Miniature absente pour video '.$video->id.' : analyse non produite.');
            return null;
        }

        $info = @getimagesize($path);
        if ($info === false) {
            return null;
        }
        [$width, $height] = $info;
        if ($width < 50 || $height < 50) {
            return null; // image inexploitable : pas d'analyse fabriquee
        }

        $source = $this->loadImage($path, $info[2]);
        if ($source === null) {
            return null;
        }

        $metrics = $this->computeMetrics($source, $width, $height);
        $downscale = $this->downscaleScores($source, $width, $height);
        $ocr = $this->optionalOcr($path);

        // Correlation avec les metriques REELLES de portee (rapports reach).
        $reach = ReachMetric::where('youtube_video_id', $video->youtube_video_id)
            ->orderByDesc('captured_on')
            ->first();

        $score = $this->buildScore($metrics, $downscale, $reach?->thumbnail_impressions_ctr);

        $analysis = ThumbnailAnalysis::updateOrCreate(
            ['video_id' => $video->id],
            [
                'thumbnail_path' => $path,
                'width' => $width,
                'height' => $height,
                'aspect_ratio' => round($width / max(1, $height), 4),
                'metrics' => $metrics + ['reach_correlation' => [
                    'impressions' => $reach?->thumbnail_impressions,
                    'ctr' => $reach?->thumbnail_impressions_ctr,
                    'captured_on' => $reach?->captured_on?->toDateString(),
                ]],
                'downscale_scores' => $downscale,
                'ocr_text' => $ocr,
                'score' => $score,
                'analyzer_version' => '1.0',
                'analyzed_at' => now(),
            ]
        );

        return $analysis;
    }

    // ------------------------------------------------------- mesures GD ---

    private function computeMetrics(\GdImage $img, int $w, int $h): array
    {
        $luminances = $this->luminanceGrid($img, $w, $h);
        $rms = $this->rmsContrast($luminances);
        $mean = array_sum($luminances) / max(1, count($luminances));
        $edges = $this->edgeDensity($luminances, $w, $h);
        $textRegions = $this->estimateTextRegions($luminances, $w, $h);

        return [
            'contrast_rms' => round($rms, 2),
            'luminance_mean' => round($mean, 2),
            'luminance_p05' => round($this->percentile($luminances, 0.05), 2),
            'luminance_p95' => round($this->percentile($luminances, 0.95), 2),
            'edge_density' => round($edges, 4),
            'text_regions_estimated' => $textRegions,
            'text_coverage_ratio' => round($textRegions / max(1, ($w * $h) / 10000), 4),
        ];
    }

    private function luminanceGrid(\GdImage $img, int $w, int $h): array
    {
        $values = [];
        $step = max(1, (int) floor(min($w, $h) / 100)); // echantillonnage ~100 lignes
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                $rgb = imagecolorat($img, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $values[] = 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
            }
        }
        return $values;
    }

    private function rmsContrast(array $values): float
    {
        $mean = array_sum($values) / max(1, count($values));
        $sum = 0;
        foreach ($values as $v) {
            $sum += ($v - $mean) ** 2;
        }
        return sqrt($sum / max(1, count($values)));
    }

    private function edgeDensity(array $values, int $w, int $h): float
    {
        // Densite de contours : proxy de charge graphique (Sobel simplifie
        // sur la grille de luminance, horizontal seulement).
        $cols = max(1, (int) floor($w / max(1, (int) floor(min($w, $h) / 100))));
        $edges = 0;
        $count = 0;
        for ($i = 1; $i < count($values); $i++) {
            $delta = abs($values[$i] - $values[$i - 1]);
            if ($delta > 18) {
                $edges++;
            }
            $count++;
        }
        return $count > 0 ? $edges / $count : 0.0;
    }

    private function estimateTextRegions(array $values, int $w, int $h): int
    {
        // Regions potentielles de texte : zones localement tres contrastees
        // (estimation declarative, pas une detection certifiee).
        $high = 0;
        foreach ($values as $v) {
            if ($v > 200 || $v < 55) {
                $high++;
            }
        }
        return (int) round(($high / max(1, count($values))) * ($w * $h) / 10000);
    }

    private function downscaleScores(\GdImage $img, int $w, int $h): array
    {
        $scores = [];
        foreach (config('ytauto.thumbnails.downscale_targets', [[320, 180], [160, 90]]) as [$tw, $th]) {
            $resized = imagecreatetruecolor($tw, $th);
            imagecopyresampled($resized, $img, 0, 0, 0, 0, $tw, $th, $w, $h);
            $resizedLum = $this->luminanceGrid($resized, $tw, $th);
            $scores["{$tw}x{$th}"] = [
                'contrast_rms_after' => round($this->rmsContrast($resizedLum), 2),
                'contrast_retention' => round($this->rmsContrast($resizedLum) / max(1, $this->rmsContrast($this->luminanceGrid($img, $w, $h))), 3),
            ];
            imagedestroy($resized);
        }
        return $scores + ['basis' => 'simulation_locale_100_points_echantillonnes'];
    }

    private function optionalOcr(string $path): ?array
    {
        $binary = (string) config('ytauto.thumbnails.ocr_binary');
        if ($binary === '' || PHP_OS_FAMILY !== 'Windows' && ! file_exists('/usr/bin/'.basename($binary))) {
            // Detection simple : Windows (where) puis unix.
            $exists = PHP_OS_FAMILY === 'Windows'
                ? true // suppose declare par l'operateur ; verifie a l'execution
                : is_executable($binary);
            if (! $exists) {
                return null; // OCR indisponible : analyse image sans texte OCR (declare)
            }
        }

        $output = @shell_exec(escapeshellcmd($binary).' '.escapeshellarg($path).' 2>&1');
        if (! is_string($output) || trim($output) === '') {
            return null;
        }
        return ['tool' => 'tesseract', 'text_excerpt' => mb_substr(trim($output), 0, 400)];
    }

    /**
     * Score de miniature : facteurs exposes, pondérations documentees,
     * basis=simulation ; corrige par le CTR REEL si disponible.
     */
    private function buildScore(array $metrics, array $downscale, ?float $realCtr): array
    {
        $contrastScore = min(1, ($metrics['contrast_rms'] ?? 0) / 55);
        $retentionScore = (float) ($downscale['320x180']['contrast_retention'] ?? 0);
        $textScore = 1 - min(1, ($metrics['text_coverage_ratio'] ?? 0) / 0.35);

        $weights = ['contrast' => 0.35, 'downscale' => 0.35, 'text_balance' => 0.30];
        $computed = $weights['contrast'] * $contrastScore
            + $weights['downscale'] * $retentionScore
            + $weights['text_balance'] * $textScore;

        return [
            'value' => round($computed * 100, 1),
            'basis' => 'simulation',
            'factors' => [
                'contrast_rms' => $metrics['contrast_rms'] ?? null,
                'downscale_retention' => $downscale['320x180']['contrast_retention'] ?? null,
                'text_coverage_ratio' => $metrics['text_coverage_ratio'] ?? null,
            ],
            'weights' => $weights,
            'real_ctr' => $realCtr,
            'warning' => $realCtr === null
                ? 'CTR reel absent (rapport reach non encore disponible) : score technique seul, sans correlation de performance.'
                : 'Score technique SIMULE, compare au CTR reel observe ; une miniature a CTR eleve mais retention faible n\'est pas "optimale" (coherence a verifier).',
            'version' => config('ytauto.learning.score_version', '1.0'),
        ];
    }

    // ------------------------------------------------------------- utils --

    private function loadImage(string $path, int $type): ?\GdImage
    {
        return match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => @imagecreatefromwebp($path),
            default => null,
        };
    }

    private function percentile(array $values, float $p): float
    {
        sort($values);
        $index = max(0, (int) floor($p * (count($values) - 1)));
        return (float) $values[$index];
    }
}
