<?php

namespace App\Console\Commands;

use App\Models\Recommendation;
use App\Services\Learning\RecommendationService;
use Illuminate\Console\Command;
use RuntimeException;

/**
 * `l6:apply --approved-only` : seul point d'entree manuel pour rendre des
 * recommandations approuvees exportables via le contrat L6 -> L2.
 * Aucune ecriture hors l6_*, aucune publication, aucun appel L2/L3/L4.
 */
class ApplyStrategiesCommand extends Command
{
    protected $signature = 'l6:apply
        {--approved-only : Obligatoire : n\'appliquer que des recommandations deja approuvees}
        {--dry-run : Afficher le plan sans aucune ecriture}
        {--rollback= : ID d\'une recommandation applied a retirer du contrat}
        {--language= : Limiter a fr ou ar}
        {--actor=operator : Acteur trace dans l\'audit L6}';

    protected $description = 'Appliquer/rollback les strategies approuvees (guarde, auditee, L6 interne uniquement)';

    public function handle(RecommendationService $service): int
    {
        $actor = substr((string) $this->option('actor'), 0, 64) ?: 'operator';
        $dryRun = (bool) $this->option('dry-run');
        $rollback = $this->option('rollback');

        try {
            if ($rollback !== null && $rollback !== '') {
                $id = (int) $rollback;
                if ($dryRun) {
                    $this->line("[dry-run] rollback de la recommandation #{$id} (aucune ecriture).");

                    return self::SUCCESS;
                }

                $result = $service->rollback($id, $actor);
                $this->info("Rollback #{$id} audite (audit #{$result['audit_id']}).");

                return self::SUCCESS;
            }

            if (! $this->option('approved-only')) {
                $this->error('Refus : l6:apply exige --approved-only (aucune application implicite).');

                return self::FAILURE;
            }

            $language = $this->option('language') ? strtolower((string) $this->option('language')) : null;
            $eligible = Recommendation::query()
                ->where('status', 'approved')
                ->when($language, fn ($q) => $q->where('language', $language))
                ->orderBy('id')
                ->get();

            if ($dryRun) {
                foreach ($eligible as $recommendation) {
                    $this->line("[dry-run] #{$recommendation->id} {$recommendation->strategy_key}/{$recommendation->language} v{$recommendation->version}");
                }
                $this->line('[dry-run] '.count($eligible)." strategie(s) eligible(s), aucune ecriture.");

                return self::SUCCESS;
            }

            $applied = 0;
            foreach ($eligible as $recommendation) {
                $result = $service->apply($recommendation->id, $actor);
                if ($result['applied']) {
                    $applied++;
                    $this->info("#{$recommendation->id} {$recommendation->strategy_key} appliquee (audit #{$result['audit_id']}).");
                }
            }
            $this->line("{$applied} strategie(s) rendue(s) exportable(s) ; aucune ecriture L1-L5.");

            return self::SUCCESS;
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
    }
}
