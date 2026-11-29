<?php

namespace App\Services\Google;

use App\Models\ApiEvent;
use App\Models\ChannelConnection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * GoogleOAuthClient — OAuth 2.0 web-server flow documente, DEUX projets
 * Google Cloud Analytics distincts (FR/AR), separes des projets d'upload L4.
 *
 *  authorization : GET  accounts.google.com/o/oauth2/v2/auth
 *                   (access_type=offline, prompt=consent, state anti-CSRF)
 *  token          : POST oauth2.googleapis.com/token (code|refresh_token)
 *  revoke         : POST oauth2.googleapis.com/revoke
 *  scope          : https://www.googleapis.com/auth/yt-analytics.readonly
 *  PKCE           : non documente pour ce flow -> securite par state+secret.
 */
class GoogleOAuthClient
{
    /** URL d'autorisation pour une chaine (projet Analytics dedie). */
    public function authorizeUrl(string $channelCode): string
    {
        $conf = $this->projectConfig($channelCode);
        $state = Str::random(40);
        Cache::put("l6_oauth_state_{$channelCode}", $state, 600);

        $params = http_build_query([
            'client_id' => $conf['client_id'],
            'redirect_uri' => $this->redirectUri($channelCode),
            'response_type' => 'code',
            'scope' => config('ytauto.oauth.scope'),
            'access_type' => config('ytauto.oauth.access_type'),
            'prompt' => config('ytauto.oauth.prompt'),
            'state' => $state,
        ]);

        return config('ytauto.oauth.auth_url').'?'.$params;
    }

    /**
     * Retour d'autorisation : cree/met a jour la connexion chiffree.
     * L'ID de chaine YouTube est repris de l4_channels (donnee metier reelle).
     */
    public function handleCallback(string $channelCode, ?string $code, ?string $state): ChannelConnection
    {
        $conf = $this->projectConfig($channelCode);
        $expected = Cache::get("l6_oauth_state_{$channelCode}");

        if ($code === null || $state === null || ! hash_equals((string) $expected, (string) $state)) {
            $this->log($channelCode, 'state_mismatch');
            throw new RuntimeException('Parametre state invalide (anti-CSRF). Relancez l\'autorisation.');
        }
        Cache::forget("l6_oauth_state_{$channelCode}");

        $response = Http::asForm()->post(config('ytauto.oauth.token_url'), [
            'client_id' => $conf['client_id'],
            'client_secret' => $conf['client_secret'],
            'code' => $code,
            'grant_type' => 'authorization_code',
            'redirect_uri' => $this->redirectUri($channelCode),
        ]);

        if (! $response->successful()) {
            $this->log($channelCode, 'token_exchange_failed', $response->status());
            throw new RuntimeException('Echange du code Google echoue : '.mb_substr((string) $response->body(), 0, 300));
        }

        $tokens = $response->json();

        // ID de chaine YouTube : la donnee metier fiable est l4_channels.
        $channel = \Illuminate\Support\Facades\DB::table('l4_channels')
            ->where('code', $channelCode)
            ->first();
        $expectedChannelId = $channel->youtube_channel_id ?? null;
        if (! is_string($expectedChannelId) || trim($expectedChannelId) === '') {
            throw new RuntimeException(
                "Chaine {$channelCode} introuvable ou youtube_channel_id absent dans l4_channels : autorisation refusee (pas d'association implicite)."
            );
        }

        $grantedScopes = $this->normalizeScopes((string) ($tokens['scope'] ?? ''));
        $requiredScope = (string) config('ytauto.oauth.scope');
        $missingRequired = $requiredScope !== '' && ! in_array($requiredScope, $grantedScopes, true);

        $connection = ChannelConnection::updateOrCreate(
            ['channel_code' => $channelCode],
            [
                'google_project_id' => $conf['project_id'],
                'youtube_channel_id' => $expectedChannelId,
                'scopes_granted' => $grantedScopes,
                'token_expires_at' => now()->addSeconds((int) ($tokens['expires_in'] ?? 3600)),
                'status' => $missingRequired ? 'error' : 'connected',
                'authorized_at' => now(),
                'last_error' => $missingRequired
                    ? 'Scope Analytics readonly manquant : autorisation refusee, aucune collecte possible.'
                    : null,
            ]
        );
        $connection->setClientId($conf['client_id']);
        $connection->setClientSecret($conf['client_secret']);
        $connection->setAccessToken((string) ($tokens['access_token'] ?? ''));
        $connection->setRefreshToken((string) ($tokens['refresh_token'] ?? $connection->getRefreshToken() ?? ''));
        $connection->save();

        $this->log($channelCode, $missingRequired ? 'scope_missing' : 'authorized', 200);

        if ($missingRequired) {
            throw new RuntimeException(
                "Scope obligatoire absent pour {$channelCode}. Scope requis : {$requiredScope}."
            );
        }

        $this->verifyChannelAccess($connection);
        $connection->refresh();

        return $connection;
    }

    /**
     * Token d'acces valide (refresh automatique documente ; un echec =>
     * connexion marquee expired, JAMAIS de suppression des donnees historiques).
     */
    public function validAccessToken(ChannelConnection $connection): string
    {
        if (! $connection->isConnected() && $connection->status !== 'expired') {
            throw new RuntimeException("Connexion Google de la chaine {$connection->channel_code} non active ({$connection->status}).");
        }

        if ($connection->token_expires_at && $connection->token_expires_at->isFuture()) {
            $token = $connection->getAccessToken();
            if ($token !== null) {
                return $token;
            }
        }

        return $this->refresh($connection);
    }

    public function refresh(ChannelConnection $connection): string
    {
        $conf = $this->projectConfig($connection->channel_code);
        $refreshToken = $connection->getRefreshToken();
        if ($refreshToken === null) {
            $connection->status = 'expired';
            $connection->last_error = 'Refresh token absent : reautorisation requise.';
            $connection->save();
            throw new RuntimeException('Refresh token absent : reautorisation Google requise.');
        }

        $response = Http::asForm()->post(config('ytauto.oauth.token_url'), [
            'client_id' => $conf['client_id'],
            'client_secret' => $conf['client_secret'],
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ]);

        if (! $response->successful()) {
            $connection->status = 'expired';
            $connection->last_error = mb_substr('Refresh echoue : '.(string) $response->body(), 0, 400);
            $connection->save();
            $this->log($connection->channel_code, 'refresh_failed', $response->status());
            // Les donnees historiques collectees restent intactes.
            throw new RuntimeException('Refresh token Google invalide/expire : reautorisation requise (dashboard > Connexions).');
        }

        $tokens = $response->json();
        $connection->setAccessToken((string) $tokens['access_token']);
        $connection->token_expires_at = now()->addSeconds((int) ($tokens['expires_in'] ?? 3600));
        $connection->status = 'connected';
        $connection->last_error = null;
        $connection->save();
        $this->log($connection->channel_code, 'refreshed', 200);

        return (string) $tokens['access_token'];
    }

    /**
     * Verifie que le token peut lire les analytics de la chaine attendue.
     * Lecture seule : une requete Analytics minimale sur l'ID de chaine connu
     * dans l4_channels. Aucun scope de publication, aucune ecriture YouTube.
     */
    private function verifyChannelAccess(ChannelConnection $connection): void
    {
        $expected = (string) $connection->youtube_channel_id;
        if ($expected === '') {
            $connection->status = 'error';
            $connection->last_error = 'youtube_channel_id absent : verification d\'identite impossible.';
            $connection->save();
            throw new RuntimeException('Identite de chaine non verifiable : youtube_channel_id absent.');
        }

        $token = $this->validAccessToken($connection);
        $end = now()->toDateString();
        $start = now()->subDays(2)->toDateString();

        $response = Http::timeout(20)
            ->withToken($token)
            ->acceptJson()
            ->get(config('ytauto.youtube.analytics_reports'), [
                'ids' => 'channel=='.$expected,
                'startDate' => $start,
                'endDate' => $end,
                'metrics' => 'views',
                'dimensions' => 'day',
            ]);

        if ($response->status() === 401 || $response->status() === 403) {
            $connection->status = 'error';
            $connection->last_error = 'Autorisation refusee pour la chaine attendue (identite ou scope invalide).';
            $connection->save();
            $this->log($connection->channel_code, 'channel_identity_denied', $response->status());
            throw new RuntimeException(
                "La connexion {$connection->channel_code} n'a pas acces en lecture a la chaine attendue. Verifiez le compte Google autorise."
            );
        }

        if (! $response->successful()) {
            $connection->status = 'error';
            $connection->last_error = 'Verification d\'identite Analytics echouee (HTTP '.$response->status().').';
            $connection->save();
            $this->log($connection->channel_code, 'channel_identity_check_failed', $response->status());
            throw new RuntimeException('Verification d\'identite Analytics impossible (HTTP '.$response->status().').');
        }

        $connection->status = 'connected';
        $connection->last_error = null;
        $connection->save();
        $this->log($connection->channel_code, 'channel_identity_verified', 200);
    }

    private function normalizeScopes(string $scope): array
    {
        return collect(preg_split('/\s+/', trim($scope)) ?: [])
            ->filter(fn ($s) => is_string($s) && $s !== '')
            ->unique()
            ->values()
            ->all();
    }

    /** Revocation propre (deconnexion) : tokens detruits localement aussi. */
    public function revoke(ChannelConnection $connection): void
    {
        $token = $connection->getAccessToken();
        if ($token !== null) {
            try {
                Http::asForm()->post(config('ytauto.oauth.revoke_url'), ['token' => $token]);
            } catch (\Throwable $e) {
                // la revocation distante peut deja etre faite ; on deconnecte localement.
            }
        }
        $connection->status = 'disabled';
        $connection->setAccessToken(null);
        $connection->setRefreshToken(null);
        $connection->last_error = 'Deconnecte par l\'operateur (historique conserve).';
        $connection->save();
        $this->log($connection->channel_code, 'revoked');
    }

    public function redirectUri(string $channelCode): string
    {
        return rtrim(config('app.url'), '/').'/google/'.$channelCode.'/callback';
    }

    /** Configuration du projet Analytics de la chaine (erreurs explicites). */
    public function projectConfig(string $channelCode): array
    {
        $conf = config('ytauto.google_projects.'.$channelCode);
        if (! is_array($conf)) {
            throw new RuntimeException("Chaine inconnue : {$channelCode} (metier : fr|ar).");
        }
        if (empty($conf['client_id']) || empty($conf['client_secret'])) {
            throw new RuntimeException(
                "Projet Analytics {$channelCode} non configure : renseignez YOUTUBE_ANALYTICS_".strtoupper($channelCode)."_CLIENT_ID/SECRET dans .env (projets NOUVEAUX, separes des projets d'upload L4)."
            );
        }
        return $conf;
    }

    private function log(string $channel, string $event, ?int $status = null): void
    {
        ApiEvent::create([
            'scope' => 'oauth.'.$channel,
            'event' => $event,
            'http_status' => $status,
            'context' => null,
            'created_at' => now(),
        ]);
    }
}
