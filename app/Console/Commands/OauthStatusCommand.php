<?php

namespace App\Console\Commands;

use App\Models\ChannelConnection;
use Illuminate\Console\Command;

class OauthStatusCommand extends Command
{
    protected $signature = 'l6:oauth:status';

    protected $description = 'Etat des deux connexions Google Analytics (fr|ar) : tokens, projets, quotas';

    public function handle(): int
    {
        $rows = [];
        foreach (['fr', 'ar'] as $code) {
            $connection = ChannelConnection::where('channel_code', $code)->first();
            $quota = \App\Models\QuotaUsage::where('channel_code', $code)
                ->where('usage_date', now()->toDateString())->get();

            $rows[] = [
                $code,
                $connection?->google_project_id ?? '-',
                $connection?->status ?? 'jamais autorisee',
                $connection?->token_expires_at?->format('Y-m-d H:i') ?? '-',
                $quota->map(fn ($q) => "{$q->api}={$q->units_used}")->implode(' ') ?: '0',
                mb_substr((string) ($connection?->last_error ?? ''), 0, 40),
            ];
        }

        $this->table(['Chaine', 'Projet Google', 'Statut', 'Token expire', 'Quotas du jour', 'Erreur'], $rows);
        return self::SUCCESS;
    }
}
