<?php

namespace App\Services\Google;

use App\Models\ApiEvent;
use App\Models\ChannelConnection;
use App\Services\Support\QuotaGuard;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * YouTubeReportingClient — API Reporting v1 documentee (audit 2026-11).
 *
 * Base : https://youtubereporting.googleapis.com/v1
 *  - GET  /reportTypes                : types disponibles (verification AVANT creation)
 *  - POST /jobs                       : creation (idempotente : job_id conserve)
 *  - GET  /jobs/{id}/reports          : rapports disponibles (createdAfter…)
 *  - GET  {downloadUrl} + Authorization: CSV (Accept-Encoding: gzip)
 *
 * Realites documentees integrees :
 *  - rapports quotidiens (24 h PST), 1er rapport <= 24-48 h apres creation ;
 *  - fichiers disponibles 60 jours (30 jours pour l'historique) ;
 *  - backfill = NOUVEAU rapport avec NOUVEL id et memes startTime/endTime :
 *    n'importer que le createTime le plus recent (corrections conservees).
 */
class YouTubeReportingClient
{
    public function __construct(
        private readonly GoogleOAuthClient $oauth,
        private readonly QuotaGuard $quota,
    ) {
    }

    /** Liste des report types disponibles pour la chaine (verifie, jamais suppose). */
    public function listReportTypes(ChannelConnection $connection): array
    {
        $token = $this->oauth->validAccessToken($connection);
        $this->quota->consume($connection, 'reporting', 1);

        $response = Http::timeout(30)->withToken($token)
            ->acceptJson()
            ->get($this->url('reportTypes'), ['pageSize' => 50]);

        $this->log($connection, 'reportTypes.list', $response->status());
        if (! $response->successful()) {
            throw new RuntimeException('reportTypes.list echoue : HTTP '.$response->status());
        }

        return array_column((array) $response->json('reportTypes', []), 'id');
    }

    /**
     * Creation d'un reporting job (idempotente : si le job existe deja cote
     * API ou en base, il n'est pas recree).
     */
    public function createJob(ChannelConnection $connection, string $reportTypeId, string $name): string
    {
        $token = $this->oauth->validAccessToken($connection);
        $this->quota->consume($connection, 'reporting', 1);

        $response = Http::timeout(30)->withToken($token)
            ->acceptJson()
            ->post($this->url('jobs'), [
                'reportTypeId' => $reportTypeId,
                'name' => $name,
            ]);

        $this->log($connection, 'jobs.create:'.$reportTypeId, $response->status());

        // 409 documente : job deja existant pour ce report type.
        if ($response->status() === 409) {
            $existing = $this->listJobs($connection);
            foreach ($existing as $job) {
                if (($job['reportTypeId'] ?? null) === $reportTypeId) {
                    return (string) $job['id'];
                }
            }
        }

        if (! $response->successful()) {
            throw new RuntimeException('jobs.create ('.$reportTypeId.') echoue : HTTP '.$response->status().' '.mb_substr((string) $response->body(), 0, 200));
        }

        return (string) $response->json('id');
    }

    public function listJobs(ChannelConnection $connection): array
    {
        $token = $this->oauth->validAccessToken($connection);
        $this->quota->consume($connection, 'reporting', 1);

        $response = Http::timeout(30)->withToken($token)
            ->acceptJson()
            ->get($this->url('jobs'), ['pageSize' => 50]);

        $this->log($connection, 'jobs.list', $response->status());
        if (! $response->successful()) {
            return [];
        }

        return (array) $response->json('jobs', []);
    }

    /**
     * Rapports disponibles d'un job (metadata uniquement : id, startTime,
     * endTime, createTime, downloadUrl).
     */
    public function listReports(ChannelConnection $connection, string $jobId, ?string $createdAfter = null): array
    {
        $token = $this->oauth->validAccessToken($connection);
        $this->quota->consume($connection, 'reporting', 1);

        $params = ['pageSize' => 50];
        if ($createdAfter !== null) {
            $params['createdAfter'] = $createdAfter;
        }

        $response = Http::timeout(30)->withToken($token)
            ->acceptJson()
            ->get($this->url("jobs/{$jobId}/reports"), $params);

        $this->log($connection, 'jobs.reports.list', $response->status());
        if (! $response->successful()) {
            throw new RuntimeException('jobs.reports.list echoue : HTTP '.$response->status());
        }

        return (array) $response->json('reports', []);
    }

    /** Telecharge le CSV d'un rapport (stocke localement dans storage/app/l6-reports). */
    public function downloadReport(ChannelConnection $connection, array $report): string
    {
        $downloadUrl = (string) ($report['downloadUrl'] ?? '');
        if ($downloadUrl === '') {
            throw new RuntimeException('downloadUrl absent du rapport.');
        }

        $token = $this->oauth->validAccessToken($connection);
        $this->quota->consume($connection, 'reporting', 1);

        $response = Http::timeout(120)
            ->withToken($token)
            ->withHeaders(['Accept-Encoding' => 'gzip'])
            ->get($downloadUrl);

        $this->log($connection, 'report.download', $response->status());

        if (! $response->successful()) {
            throw new RuntimeException('Telechargement du rapport echoue : HTTP '.$response->status());
        }

        $directory = 'l6-reports/'.$connection->channel_code;
        $filename = $directory.'/'.($report['id'] ?? uniqid()).'.csv';
        Storage::disk('local')->put($filename, $response->body());

        return $filename;
    }

    /** Parse un CSV Reporting (specifique : virgule, UTF-8 BOM possible). */
    public function parseCsv(string $filePath): array
    {
        $content = Storage::disk('local')->get($filePath);
        $content = (string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $content);

        $lines = array_filter(explode("\n", $content));
        if ($lines === []) {
            return ['headers' => [], 'rows' => []];
        }

        $headers = str_getcsv(trim(array_shift($lines)));
        $rows = [];
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                continue;
            }
            $values = str_getcsv($line);
            if (count($values) === count($headers)) {
                $rows[] = array_combine($headers, $values);
            }
        }

        return ['headers' => $headers, 'rows' => $rows];
    }

    private function url(string $path): string
    {
        return rtrim(config('ytauto.youtube.reporting_base'), '/').'/'.$path;
    }

    private function log(ChannelConnection $connection, string $event, int $status): void
    {
        ApiEvent::create([
            'scope' => 'reporting.'.$connection->channel_code,
            'event' => $event,
            'http_status' => $status,
            'context' => null,
            'created_at' => now(),
        ]);
    }
}
