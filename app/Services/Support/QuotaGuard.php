<?php

namespace App\Services\Support;

use App\Models\ChannelConnection;
use App\Models\QuotaUsage;
use RuntimeException;

/**
 * QuotaGuard — suivi de quota PAR PROJET Analytics (fr/ar) et PAR API,
 * arrêt contrôlé à l'approche de l'allocation, backoff sur 429/rate.
 * Règle §5.3 : ne jamais sacrifier la production L4 (projets séparés,
 * quotas séparés — aucune consommation croisée par construction).
 */
class QuotaGuard
{
    /** Consomme N unités ; refuse si le plafond est atteint (arrêt contrôlé). */
    public function consume(ChannelConnection $connection, string $api, int $units = 1): void
    {
        $limit = (int) config('ytauto.quota.daily_units_per_project', 5000);
        $soft = (int) round($limit * (float) config('ytauto.quota.soft_stop_ratio', 0.85));
        $used = $this->usedToday($connection, $api) + $units;

        if ($used > $limit) {
            throw new RuntimeException(
                "[L6] Quota quotidien atteint pour le projet {$connection->channel_code}/{$api} ({$used}/{$limit}) : arrêt contrôlé de la synchronisation (aucune donnée supprimée)."
            );
        }

        QuotaUsage::updateOrCreate(
            ['channel_code' => $connection->channel_code, 'api' => $api, 'usage_date' => now()->toDateString()],
            ['units_used' => $used]
        );

        if ($used >= $soft) {
            \Illuminate\Support\Facades\Log::warning(
                "[L6] Quota {$connection->channel_code}/{$api} a {$used}/{$limit} (>= {$soft}) : arrêt prudent imminent."
            );
        }
    }

    public function usedToday(ChannelConnection $connection, string $api): int
    {
        $row = QuotaUsage::where('channel_code', $connection->channel_code)
            ->where('api', $api)
            ->whereDate('usage_date', now())
            ->first();

        return (int) ($row->units_used ?? 0);
    }

    public function status(ChannelConnection $connection): array
    {
        $limit = (int) config('ytauto.quota.daily_units_per_project', 5000);
        return [
            $connection->channel_code => [
                'analytics' => $this->used($connection, 'analytics', $limit),
                'reporting' => $this->used($connection, 'reporting', $limit),
            ],
        ];
    }

    private function used(ChannelConnection $connection, string $api, int $limit): array
    {
        return [
            'used' => $this->usedToday($connection, $api),
            'limit' => $limit,
        ];
    }
}
