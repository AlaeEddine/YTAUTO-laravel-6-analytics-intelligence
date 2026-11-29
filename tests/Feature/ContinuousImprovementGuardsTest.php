<?php

namespace Tests\Feature;

use App\Models\ChannelConnection;
use App\Services\Support\QuotaGuard;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Console\Command\Command;
use Tests\TestCase;

/** Garde-fous de la boucle continue : flags, write guard, quota, commande. */
class ContinuousImprovementGuardsTest extends TestCase
{
    public function test_les_effets_de_sortie_sont_desactivees_par_defaut(): void
    {
        $this->assertFalse(config('ytauto.features.enabled'));
        $this->assertFalse(config('ytauto.features.auto_apply'));
        $this->assertSame(14, config('ytauto.features.shadow_mode_days'));
        $this->assertSame(200, config('ytauto.features.export_limit'));
        $this->assertSame('block', config('ytauto.write_guard'));
    }

    public function test_le_write_guard_refuse_toute_ecriture_hors_prefixe_l6(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('non autorisee');

        DB::statement('CREATE TABLE zz_not_l6 (id INTEGER)');
    }

    public function test_quota_status_utilise_le_code_de_la_connexion_et_pas_fr_en_dur(): void
    {
        $guard = new class extends QuotaGuard
        {
            public function usedToday(ChannelConnection $connection, string $api): int
            {
                return 42;
            }
        };

        $status = $guard->status(new ChannelConnection(['channel_code' => 'ar']));

        $this->assertArrayHasKey('ar', $status);
        $this->assertArrayNotHasKey('fr', $status);
        $this->assertSame(42, $status['ar']['analytics']['used']);
        $this->assertSame(42, $status['ar']['reporting']['used']);
    }

    public function test_l6_apply_refuse_toute_application_implicite(): void
    {
        $this->assertSame(Command::FAILURE, Artisan::call('l6:apply'));
    }

    public function test_l6_apply_est_refuse_tant_que_l6_enabled_est_faux(): void
    {
        config()->set('ytauto.features.enabled', false);

        $this->assertSame(Command::FAILURE, Artisan::call('l6:apply', ['--approved-only' => true]));
    }
}
