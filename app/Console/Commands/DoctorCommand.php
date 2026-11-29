<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * l6:doctor - diagnostic complet sans modification de production :
 * DB partagee, contrat L4 (lecture), prefixage l6_*, repository l6_migrations,
 * connexions Google x2 (projets Analytics separes des projets L4), quotas,
 * outils optionnels (ffprobe/OCR), universe video, rapports reach.
 */
class DoctorCommand extends Command
{
    protected $signature = 'l6:doctor';

    protected $description = 'Diagnostic L6 : dependances, connexions Google, contrat L4, etat DB (aucune ecriture)';

    public function handle(): int
    {
        $this->components->info('=== YTautomation L6 - Analytics Intelligence : diagnostic ===');
        $failures = 0;
        $checks = [];

        // Base partagee.
        try {
            $database = DB::connection()->getDatabaseName();
            $checks['base'] = "Connectee : {$database}";
            if (strtolower((string) $database) !== 'joboffers') {
                $this->components->warn("ATTENTION : base '{$database}' differente de 'joboffers'.");
            }
        } catch (Throwable $e) {
            $checks['base'] = 'ERREUR : '.$e->getMessage();
            $failures++;
        }

        // Contrat de lecture L4.
        foreach (['l4_uploads' => ['id', 'channel_id', 'youtube_video_id', 'youtube_url', 'status', 'language', 'thumbnail_path_l3'],
                  'l4_channels' => ['id', 'code', 'youtube_channel_id', 'is_active']] as $table => $columns) {
            if (! Schema::hasTable($table)) {
                $checks['contrat_l4'] = 'ERREUR : table '.$table.' absente.';
                $failures++;
                continue;
            }
            foreach ($columns as $column) {
                if (! Schema::hasColumn($table, $column)) {
                    $checks['contrat_l4'] = 'ERREUR : colonne '.$table.'.'.$column.' absente (schema L4 a evolue).';
                    $failures++;
                }
            }
            $checks['contrat_l4'] ??= "OK : {$table} conforme au contrat de lecture.";
        }

        // Tables L6.
        $l6Tables = collect(Schema::getTables())->pluck('name')->filter(fn ($t) => str_starts_with($t, 'l6_'))->values();
        $checks['tables_l6'] = $l6Tables->isEmpty() ? 'Aucune table l6_* (lancez l6:migrate)' : 'OK : '.implode(', ', $l6Tables->all());

        // Repository migrations.
        $checks['migrations'] = Schema::hasTable('l6_migrations')
            ? 'OK : '.DB::table('l6_migrations')->count().' migrations l6 (repository isole l6_migrations)'
            : 'Repository l6_migrations absent (lancez l6:migrate).';

        // Connexions Google x2 (DEUX projets separes des projets L4).
        foreach (['fr', 'ar'] as $code) {
            $conf = config('ytauto.google_projects.'.$code);
            $hasCredentials = ! empty($conf['client_id']) && ! empty($conf['client_secret']);
            $connection = \App\Models\ChannelConnection::where('channel_code', $code)->first();
            $checks["google_{$code}"] = sprintf(
                '%s | projet=%s | connexion=%s%s',
                $hasCredentials ? 'credentials OK' : 'CREDENTIALS MANQUANTS (.env)',
                $conf['project_id'] ?: '(non defini)',
                $connection?->status ?? 'jamais autorisee',
                $connection && $connection->status !== 'connected' ? ' - autorisation requise (l6:oauth:authorize '.$code.')' : ''
            );
            if (! $hasCredentials) {
                $failures++;
            }
        }

        // Quotas du jour (par projet).
        foreach (['fr', 'ar'] as $code) {
            $used = \App\Models\QuotaUsage::where('channel_code', $code)->where('usage_date', now()->toDateString())->get();
            $checks["quota_{$code}"] = $used->isEmpty()
                ? 'aucune unite consommee aujourd\'hui'
                : $used->map(fn ($q) => "{$q->api}: {$q->units_used}")->implode(', ');
        }

        // Outils optionnels (detectes, jamais supposes).
        $checks['outils'] = sprintf(
            'GD=%s | ffprobe declare=%s (detection a l\'usage) | OCR declare=%s (optionnel)',
            extension_loaded('gd') ? 'present' : 'ABSENT (analyses miniatures impossibles)',
            config('ytauto.thumbnails.ffprobe_binary') ?: 'non',
            config('ytauto.thumbnails.ocr_binary') ?: 'non'
        );

        // Rapports reach importes.
        $checks['reach'] = \App\Models\ReachMetric::count().' lignes de portee (impressions/CTR) importees';
        $checks['retention'] = \App\Models\RetentionPoint::count().' points de retention stockes';

        foreach ($checks as $label => $value) {
            if (str_starts_with($value, 'ERREUR') || str_contains($value, 'CREDENTIALS MANQUANTS') || str_contains($value, 'ABSENT')) {
                $this->components->error("[{$label}] {$value}");
            } elseif (str_starts_with($value, 'ATTENTION') || str_contains($value, 'absent')) {
                $this->components->warn("[{$label}] {$value}");
            } else {
                $this->components->twoColumnDetail("[{$label}]", $value);
            }
        }

        return $failures > 0 ? self::FAILURE : self::SUCCESS;
    }
}
