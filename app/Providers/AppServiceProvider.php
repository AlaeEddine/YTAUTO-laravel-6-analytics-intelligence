<?php

namespace App\Providers;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Database\Eloquent\Model;

class AppServiceProvider extends ServiceProvider
{
    /**
     * L6 - Analytics Intelligence : bootstrap applicatif.
     *  - migrations isolees (database/migrations/l6, repository l6_migrations) ;
     *  - garde d'ecriture DB : aucune ecriture hors tables l6_* (base partagee) ;
     *  - enregistrement des services du domaine.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Services\Google\GoogleOAuthClient::class);
        $this->app->singleton(\App\Services\Google\YouTubeAnalyticsClient::class);
        $this->app->singleton(\App\Services\Google\YouTubeReportingClient::class);
        $this->app->singleton(\App\Services\Analytics\SnapshotSyncService::class);
        $this->app->singleton(\App\Services\Analytics\ReachImportService::class);
        $this->app->singleton(\App\Services\Analytics\RetentionAnalysisService::class);
        $this->app->singleton(\App\Services\Thumbnails\ThumbnailAnalysisService::class);
        $this->app->singleton(\App\Services\Thumbnails\MobileQualityService::class);
        $this->app->singleton(\App\Services\Video\VideoQualityService::class);
        $this->app->singleton(\App\Services\Video\EditorialFeatureService::class);
        $this->app->singleton(\App\Services\Learning\LearningEngine::class);
        $this->app->singleton(\App\Services\Learning\RecommendationService::class);
        $this->app->singleton(\App\Services\Support\QuotaGuard::class);
        $this->app->singleton(\App\Services\Support\VideoUniverseService::class);
    }

    public function boot(): void
    {
        // Migrations isolees L6 (repository l6_migrations).
        $this->loadMigrationsFrom(database_path('migrations/l6'));

        if ($this->app->environment('local')) {
            Model::preventLazyLoading(! $this->app->isProduction());
        }

        $this->installWriteGuard();
    }

    /**
     * Garde d'ecriture : la base joboffers est partagee avec L1-L5 ; L6 n'ecrit
     * QUE dans ses tables l6_*. Toute autre cible = blocage (mode block).
     */
    private function installWriteGuard(): void
    {
        $mode = config('ytauto.write_guard', 'block');
        if ($mode === 'off') {
            return;
        }

        DB::listen(function ($query) use ($mode) {
            $sql = strtoupper(trim($query->sql));
            $isWrite = false;
            foreach (['INSERT', 'UPDATE', 'DELETE', 'REPLACE', 'ALTER', 'DROP', 'TRUNCATE', 'CREATE'] as $word) {
                if (str_starts_with($sql, $word)) {
                    $isWrite = true;
                    break;
                }
            }
            if (! $isWrite) {
                return;
            }

            foreach ($this->extractTableNames($query->sql) as $table) {
                $clean = strtolower(trim($table, "` \t\n\r\x0B"));
                if ($clean === '') {
                    continue;
                }
                if (! str_starts_with($clean, 'l6_')) {
                    $message = "[GARDE ECRITURE L6] Requete d'ecriture refusee sur table non autorisee : {$clean} (SQL : {$query->sql})";
                    Log::critical($message);
                    if ($mode === 'block') {
                        throw new \RuntimeException($message);
                    }
                }
            }
        });
    }

    private function extractTableNames(string $sql): array
    {
        $patterns = [
            '/\b(?:INSERT\s+(?:IGNORE\s+)?INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+`?([a-zA-Z0-9_.]+)`?/i',
            '/\b(?:ALTER\s+TABLE|DROP\s+TABLE|TRUNCATE(?:\s+TABLE)?|CREATE\s+TABLE(?:\s+IF\s+NOT\s+EXISTS)?)\s+`?([a-zA-Z0-9_.]+)`?/i',
            '/\bFROM\s+([a-zA-Z0-9_.]+)\s+(?:FOR\s+UPDATE|LOCK\s+IN)/i',
        ];
        $found = [];
        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $sql, $matches)) {
                foreach ($matches[1] as $name) {
                    $parts = explode(' ', trim($name));
                    $found[] = trim($parts[0], "`");
                }
            }
        }
        return array_values(array_unique($found));
    }
}
