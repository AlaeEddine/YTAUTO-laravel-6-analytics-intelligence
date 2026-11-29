<?php

namespace App\Services\Thumbnails;

use App\Models\DeviceMetric;
use App\Models\ThumbnailAnalysis;
use App\Models\VideoRow;
use App\Models\VideoScore;

/**
 * MobileQualityService — §7.6 : la priorite metier.
 *
 * DISTINCTION OBLIGATOIRE (implementee structurellement) :
 *  1. PERFORMANCES MOBILES REELLEMENT OBSERVEES (deviceType MOBILE des API) ;
 *  2. SIMULATION technique de lisibilite sur petits ecrans (downscale) ;
 *  3. Estimation de qualite visuelle (score = simulation, jamais une mesure).
 * Un score de simulation n'est JAMAIS present comme une mesure YouTube.
 */
class MobileQualityService
{
    public function mobilePerformance(string $channelCode, int $days = 30): array
    {
        $rows = DeviceMetric::where('channel_code', $channelCode)
            ->where('captured_on', '>=', now()->subDays($days)->toDateString())
            ->get();

        $byDevice = $rows->groupBy('device_type')->map(function ($group) {
            return [
                'views' => (int) $group->sum('views'),
                'engaged_views' => (int) $group->sum('engaged_views'),
                'estimated_minutes_watched' => (int) $group->sum('estimated_minutes_watched'),
            ];
        })->toArray();

        $mobile = $byDevice['MOBILE'] ?? ['views' => 0];
        $total = array_sum(array_map(fn ($d) => $d['views'], $byDevice));

        return [
            'basis' => 'measured (YouTube deviceType, dimension documentee)',
            'by_device' => $byDevice,
            'mobile_views_share' => $total > 0 ? round($mobile['views'] / $total, 4) : null,
            'mobile_engaged_ratio' => ($mobile['views'] ?? 0) > 0
                ? round(($mobile['engaged_views'] ?? 0) / $mobile['views'], 4)
                : null,
            'sample_days' => $rows->count() > 0 ? $rows->unique('captured_on')->count() : 0,
        ];
    }

    /** Mobile Readability Score : SIMULATION declaree + facteurs exposes. */
    public function readabilityScore(VideoRow $video): ?VideoScore
    {
        $analysis = ThumbnailAnalysis::where('video_id', $video->id)->first();
        if (! $analysis || empty($analysis->downscale_scores)) {
            return null; // pas d'analyse image : pas de score fabrique
        }

        $small = (float) ($analysis->downscale_scores['160x90']['contrast_retention'] ?? 0);
        $medium = (float) ($analysis->downscale_scores['320x180']['contrast_retention'] ?? 0);
        $contrast = (float) ($analysis->metrics['contrast_rms'] ?? 0);

        $weights = ['small_screen' => 0.5, 'medium_screen' => 0.3, 'contrast' => 0.2];
        $value = 100 * ($weights['small_screen'] * $small
            + $weights['medium_screen'] * $medium
            + $weights['contrast'] * min(1, $contrast / 55));

        return VideoScore::updateOrCreate(
            ['video_id' => $video->id, 'score_key' => 'mobile_readability', 'version' => config('ytauto.learning.score_version', '1.0')],
            [
                'value' => round($value, 1),
                'factors' => [
                    'retention_160x90' => $small,
                    'retention_320x180' => $medium,
                    'contrast_rms' => $contrast,
                ],
                'weights' => $weights,
                'basis' => 'simulation',
                'calculated_at' => now(),
            ]
        );
    }

    /** Tableau comparatif video : performances mobiles REELLES par video. */
    public function videoMobilePerformance(VideoRow $video): array
    {
        $rows = DeviceMetric::where('video_id', $video->id)->get();

        return [
            'basis' => 'measured',
            'mobile' => $rows->where('device_type', 'MOBILE')->map(fn ($r) => [
                'captured_on' => $r->captured_on?->toDateString(),
                'views' => (int) $r->views,
                'engaged_views' => (int) $r->engaged_views,
            ])->values()->toArray(),
            'desktop' => $rows->where('device_type', 'DESKTOP')->map(fn ($r) => [
                'captured_on' => $r->captured_on?->toDateString(),
                'views' => (int) $r->views,
            ])->values()->toArray(),
            'warning' => 'Les performances MOBILE observees ne mesurent PAS la taille des ecrans : la simulation de lisibilite est distincte (score separate).',
        ];
    }
}
