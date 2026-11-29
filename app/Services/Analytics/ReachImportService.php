<?php

namespace App\Services\Analytics;

use App\Models\ChannelConnection;
use App\Models\ReachMetric;
use App\Models\ReportingJob;
use App\Models\ReportingReport;
use App\Services\Google\YouTubeReportingClient;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * ReachImportService — Reporting API (§7.3.C/D) :
 *  1. verifie les report types DISPONIBLES via l'API (jamais codé aveuglément) ;
 *  2. crée les jobs reach documentés (channel_reach_basic_a1 / combined) ;
 *  3. liste les rapports disponibles, télécharge les CSV, parse et importe
 *     de manière idempotente ;
 *  4. gère les BACKFILLS : un rapport de remplacement = NOUVEL id, mêmes
 *     startTime/endTime → ré-import de la période avec le createTime le
 *     plus récent (les corrections historiques ne sont jamais perdues).
 */
class ReachImportService
{
    public function __construct(private readonly YouTubeReportingClient $client)
    {
    }

    /** Etape 1+2 : verification des report types + creation des jobs. */
    public function ensureReportingJobs(ChannelConnection $connection): array
    {
        $created = [];

        // 1) Types reellement disponibles pour cette chaine authentifiee.
        $available = $this->client->listReportTypes($connection);
        Log::info('[L6] Report types disponibles ('.$connection->channel_code.')', $available);

        $wanted = (array) config('ytauto.youtube.reporting_reach_types');

        foreach ($wanted as $reportTypeId) {
            // Si le type n'est pas propose par l'API pour cette chaine :
            // NON cree, etat explicite (pas d'erreur silencieuse).
            if (! in_array($reportTypeId, $available, true)) {
                Log::warning("[L6] Report type {$reportTypeId} non disponible pour {$connection->channel_code} (non cree).");
                continue;
            }

            $existing = ReportingJob::where('channel_code', $connection->channel_code)
                ->where('report_type_id', $reportTypeId)
                ->first();

            if ($existing) {
                continue;
            }

            $jobId = $this->client->createJob(
                $connection,
                $reportTypeId,
                'L6 '.$connection->channel_code.' '.$reportTypeId
            );

            ReportingJob::create([
                'channel_code' => $connection->channel_code,
                'report_type_id' => $reportTypeId,
                'external_job_id' => $jobId,
                'name' => 'L6 '.$connection->channel_code.' '.$reportTypeId,
                'status' => 'active',
                'last_checked_at' => now(),
            ]);
            $created[] = $reportTypeId;
        }

        return $created;
    }

    /** Etape 3+4 : rapports disponibles -> telechargement -> import idempotent. */
    public function syncReports(ChannelConnection $connection): array
    {
        $stats = ['reports_seen' => 0, 'reports_downloaded' => 0, 'rows' => 0, 'backfills' => 0];

        $jobs = ReportingJob::where('channel_code', $connection->channel_code)
            ->where('status', 'active')
            ->get();

        foreach ($jobs as $job) {
            $lastCheck = $job->last_checked_at?->toIso8601String();
            try {
                $reports = $this->client->listReports($connection, (string) $job->external_job_id, $lastCheck);
            } catch (Throwable $e) {
                Log::warning('[L6] listReports echoue pour job '.$job->external_job_id.' : '.$e->getMessage());
                continue;
            }

            $stats['reports_seen'] += count($reports);

            foreach ($reports as $report) {
                try {
                    $imported = $this->downloadAndImport($connection, $job->id, $report, $job->report_type_id);
                    $stats['reports_downloaded']++;
                    $stats['rows'] += $imported['rows'];
                    $stats['backfills'] += $imported['backfill'] ? 1 : 0;
                } catch (Throwable $e) {
                    Log::warning('[L6] Rapport '.$report['id'].' non importe : '.$e->getMessage());
                }
            }

            $job->last_checked_at = now();
            $job->save();
        }

        return $stats;
    }

    /** Telecharge un rapport et l'importe (idempotent + gestion backfill). */
    private function downloadAndImport(ChannelConnection $connection, int $jobRowId, array $report, string $reportTypeId): array
    {
        $reportId = (string) $report['id'];
        $startTime = isset($report['startTime']) ? substr((string) $report['startTime'], 0, 19) : null;
        $endTime = isset($report['endTime']) ? substr((string) $report['endTime'], 0, 19) : null;
        $createTime = $report['createTime'] ?? null;

        // Idempotence simple : deja telecharge (et pas backfill plus recent).
        $existing = ReportingReport::where('external_report_id', $reportId)->first();
        if ($existing && $existing->downloaded_at !== null) {
            return ['rows' => 0, 'backfill' => false];
        }

        // Detection backfill : autre rapport, MEME periode, createTime plus ancien.
        $isBackfill = false;
        if ($startTime && $endTime) {
            $older = ReportingReport::where('start_time', $startTime)
                ->where('end_time', $endTime)
                ->where('external_report_id', '!=', $reportId)
                ->exists();
            if ($older) {
                $isBackfill = true;
            }
        }

        $file = $this->client->downloadReport($connection, $report);
        $parsed = $this->client->parseCsv($file);
        $rows = $this->importReachRows($connection, $parsed, $report, $isBackfill);

        ReportingReport::updateOrCreate(
            ['external_report_id' => $reportId],
            [
                'reporting_job_id' => $jobRowId,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'api_create_time' => $createTime,
                'downloaded_at' => now(),
                'file_path' => $file,
                'rows_imported' => $rows,
                'is_backfill' => $isBackfill,
            ]
        );

        return ['rows' => $rows, 'backfill' => $isBackfill];
    }

    /**
     * Import des lignes reach : date, channel_id, video_id,
     * video_thumbnail_impressions, video_thumbnail_impressions_ctr.
     */
    private function importReachRows(ChannelConnection $connection, array $parsed, array $report, bool $isBackfill): int
    {
        $imported = 0;
        $sourceReportId = (string) $report['id'];

        foreach ($parsed['rows'] as $row) {
            $videoId = (string) ($row['video_id'] ?? '');
            $date = substr((string) ($row['date'] ?? ''), 0, 10);
            if ($videoId === '' || $date === '') {
                continue;
            }

            $impressions = isset($row['video_thumbnail_impressions']) && $row['video_thumbnail_impressions'] !== ''
                ? (int) $row['video_thumbnail_impressions']
                : null;
            $ctr = isset($row['video_thumbnail_impressions_ctr']) && $row['video_thumbnail_impressions_ctr'] !== ''
                ? (float) $row['video_thumbnail_impressions_ctr']
                : null;

            ReachMetric::updateOrCreate(
                ['channel_code' => $connection->channel_code, 'youtube_video_id' => $videoId, 'captured_on' => $date],
                [
                    'thumbnail_impressions' => $impressions,
                    'thumbnail_impressions_ctr' => $ctr,
                    'source_report_id' => $sourceReportId,
                    // Backfill : la correction remplace la periode (idempotence par periode).
                    'replaces_report_id' => $isBackfill ? $this->previousReportFor($connection, $videoId, $date) : null,
                ]
            );
            $imported++;
        }

        return $imported;
    }

    private function previousReportFor(ChannelConnection $connection, string $videoId, string $date): ?int
    {
        return ReachMetric::where('channel_code', $connection->channel_code)
            ->where('youtube_video_id', $videoId)
            ->where('captured_on', $date)
            ->value('source_report_id');
    }
}
