<?php

namespace App\Console\Commands;

use App\Services\Google\GoogleOAuthClient;
use Illuminate\Console\Command;

/**
 * l6:oauth:authorize {fr|ar} - affiche l'URL d'autorisation Google du projet
 * Analytics de la chaine (l'operateur ouvre l'URL, autorise, L6 gere le retour).
 */
class OauthAuthorizeCommand extends Command
{
    protected $signature = 'l6:oauth:authorize {channel : fr|ar}';

    protected $description = 'URL d\'autorisation OAuth du projet Google Analytics (nouveau, separe des projets L4)';

    public function handle(GoogleOAuthClient $oauth): int
    {
        $channel = strtolower((string) $this->argument('channel'));
        if (! in_array($channel, ['fr', 'ar'], true)) {
            $this->error('Chaine invalide : fr|ar uniquement.');
            return self::FAILURE;
        }

        try {
            $url = $oauth->authorizeUrl($channel);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }

        $this->info('Ouvrez cette URL dans le navigateur, autorisez, puis revenez :');
        $this->line($url);
        $this->newLine();
        $this->line('Callback : '.rtrim(config('app.url'), '/').'/google/'.$channel.'/callback');

        return self::SUCCESS;
    }
}
