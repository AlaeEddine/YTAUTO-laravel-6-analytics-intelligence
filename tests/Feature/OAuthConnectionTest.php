<?php

namespace Tests\Feature;

use App\Models\ApiEvent;
use App\Models\ChannelConnection;
use App\Services\Google\GoogleOAuthClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\CreatesL6InMemoryDatabase;
use Tests\TestCase;

class OAuthConnectionTest extends TestCase
{
    use CreatesL6InMemoryDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createL6Database();

        Schema::create('l4_channels', function ($table) {
            $table->id();
            $table->string('code');
            $table->string('label')->nullable();
            $table->string('youtube_channel_id')->nullable();
            $table->boolean('is_active')->default(true);
        });

        \DB::table('l4_channels')->insert([
            ['id' => 1, 'code' => 'fr', 'label' => 'FR', 'youtube_channel_id' => 'UC_FR_REAL', 'is_active' => 1],
            ['id' => 2, 'code' => 'ar', 'label' => 'AR', 'youtube_channel_id' => 'UC_AR_REAL', 'is_active' => 1],
        ]);

        config()->set('app.url', 'http://l6.test');
        config()->set('ytauto.oauth.scope', 'https://www.googleapis.com/auth/yt-analytics.readonly');
        config()->set('ytauto.oauth.token_url', 'https://oauth2.googleapis.com/token');
        config()->set('ytauto.oauth.revoke_url', 'https://oauth2.googleapis.com/revoke');
        config()->set('ytauto.youtube.analytics_reports', 'https://youtubeanalytics.googleapis.com/v2/reports');

        foreach (['fr', 'ar'] as $code) {
            config()->set("ytauto.google_projects.{$code}.project_id", "proj-{$code}");
            config()->set("ytauto.google_projects.{$code}.client_id", "client-{$code}");
            config()->set("ytauto.google_projects.{$code}.client_secret", "secret-{$code}");
            config()->set("ytauto.google_projects.{$code}.channel_code", $code);
        }
    }

    private function fakeIdentityOk(string $channelId = 'UC_FR_REAL'): void
    {
        Http::fake([
            'youtubeanalytics.googleapis.com/*' => Http::response([
                'columnHeaders' => [['name' => 'day'], ['name' => 'views']],
                'rows' => [],
            ], 200),
        ]);
    }

    public function test_authorize_url_uses_channel_project_and_readonly_scope(): void
    {
        $oauth = app(GoogleOAuthClient::class);
        $url = $oauth->authorizeUrl('fr');

        $this->assertStringContainsString('client_id=client-fr', $url);
        $this->assertStringContainsString('scope=https%3A%2F%2Fwww.googleapis.com%2Fauth%2Fyt-analytics.readonly', $url);
        $this->assertStringContainsString('redirect_uri=http%3A%2F%2Fl6.test%2Fgoogle%2Ffr%2Fcallback', $url);
        $this->assertStringContainsString('access_type=offline', $url);
        $this->assertStringContainsString('prompt=consent', $url);

        $state = collect(explode('&', (string) parse_url($url, PHP_URL_QUERY)))
            ->mapWithKeys(fn ($p) => [explode('=', $p, 2)[0] => urldecode(explode('=', $p, 2)[1] ?? '')])
            ->get('state');
        $this->assertSame($state, Cache::get('l6_oauth_state_fr'));
    }

    public function test_callback_rejects_invalid_state(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('state invalide');

        app(GoogleOAuthClient::class)->handleCallback('fr', 'code', 'bad-state');
    }

    public function test_callback_persists_fr_connection_and_verifies_channel_identity(): void
    {
        $oauth = app(GoogleOAuthClient::class);
        $state = 'state-fr-ok';
        Cache::put('l6_oauth_state_fr', $state, now()->addMinutes(10));

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-fr',
                'refresh_token' => 'refresh-fr',
                'expires_in' => 3600,
                'scope' => 'https://www.googleapis.com/auth/yt-analytics.readonly',
            ], 200),
            'youtubeanalytics.googleapis.com/*' => Http::response([
                'columnHeaders' => [['name' => 'day'], ['name' => 'views']],
                'rows' => [['2026-11-01', 1]],
            ], 200),
        ]);

        $connection = $oauth->handleCallback('fr', 'auth-code-fr', $state);

        $this->assertSame('connected', $connection->status);
        $this->assertSame('fr', $connection->channel_code);
        $this->assertSame('proj-fr', $connection->google_project_id);
        $this->assertSame('UC_FR_REAL', $connection->youtube_channel_id);
        $this->assertSame(['https://www.googleapis.com/auth/yt-analytics.readonly'], $connection->scopes_granted);
        $this->assertNull($connection->last_error);

        $stored = ChannelConnection::where('channel_code', 'fr')->firstOrFail();
        $this->assertSame('access-fr', $stored->getAccessToken());
        $this->assertSame('refresh-fr', $stored->getRefreshToken());
        $this->assertSame('client-fr', $stored->getClientId());
        $this->assertSame('secret-fr', $stored->getClientSecret());

        Http::assertSent(function ($request) {
            if (str_contains($request->url(), 'youtubeanalytics.googleapis.com')) {
                return $request['ids'] === 'channel==UC_FR_REAL';
            }
            return true;
        });
    }

    public function test_fr_and_ar_connections_remain_separate(): void
    {
        $oauth = app(GoogleOAuthClient::class);

        Http::fake(function ($request) {
            if (str_contains($request->url(), 'oauth2.googleapis.com/token')) {
                $code = str_contains((string) $request['code'], 'ar') ? 'ar' : 'fr';
                return Http::response([
                    'access_token' => 'access-'.$code,
                    'refresh_token' => 'refresh-'.$code,
                    'expires_in' => 3600,
                    'scope' => 'https://www.googleapis.com/auth/yt-analytics.readonly',
                ], 200);
            }

            return Http::response([
                'columnHeaders' => [['name' => 'day'], ['name' => 'views']],
                'rows' => [],
            ], 200);
        });

        foreach (['fr' => 'UC_FR_REAL', 'ar' => 'UC_AR_REAL'] as $code => $channelId) {
            $state = 'state-'.$code;
            Cache::put('l6_oauth_state_'.$code, $state, now()->addMinutes(10));
            $oauth->handleCallback($code, 'code-'.$code, $state);
        }

        $fr = ChannelConnection::where('channel_code', 'fr')->firstOrFail();
        $ar = ChannelConnection::where('channel_code', 'ar')->firstOrFail();
        $this->assertSame('proj-fr', $fr->google_project_id);
        $this->assertSame('proj-ar', $ar->google_project_id);
        $this->assertSame('UC_FR_REAL', $fr->youtube_channel_id);
        $this->assertSame('UC_AR_REAL', $ar->youtube_channel_id);
        $this->assertSame('client-fr', $fr->getClientId());
        $this->assertSame('client-ar', $ar->getClientId());
        $this->assertSame('refresh-fr', $fr->getRefreshToken());
        $this->assertSame('refresh-ar', $ar->getRefreshToken());
    }

    public function test_callback_rejects_missing_readonly_scope(): void
    {
        $oauth = app(GoogleOAuthClient::class);
        $state = 'state-scope-bad';
        Cache::put('l6_oauth_state_fr', $state, now()->addMinutes(10));

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-fr',
                'refresh_token' => 'refresh-fr',
                'expires_in' => 3600,
                'scope' => 'https://www.googleapis.com/auth/youtube.force-ssl',
            ], 200),
        ]);

        try {
            $oauth->handleCallback('fr', 'auth-code', $state);
            $this->fail('Exception attendue pour scope manquant.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Scope obligatoire absent', $e->getMessage());
        }

        $connection = ChannelConnection::where('channel_code', 'fr')->firstOrFail();
        $this->assertSame('error', $connection->status);
        $this->assertStringContainsString('readonly', strtolower((string) $connection->last_error));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'youtubeanalytics.googleapis.com'));
    }

    public function test_callback_rejects_identity_mismatch_or_forbidden_channel(): void
    {
        $oauth = app(GoogleOAuthClient::class);
        $state = 'state-forbidden';
        Cache::put('l6_oauth_state_fr', $state, now()->addMinutes(10));

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'access-fr',
                'refresh_token' => 'refresh-fr',
                'expires_in' => 3600,
                'scope' => 'https://www.googleapis.com/auth/yt-analytics.readonly',
            ], 200),
            'youtubeanalytics.googleapis.com/*' => Http::response(['error' => 'forbidden'], 403),
        ]);

        try {
            $oauth->handleCallback('fr', 'auth-code', $state);
            $this->fail('Exception attendue pour identite refusee.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('n\'a pas acces', $e->getMessage());
        }

        $connection = ChannelConnection::where('channel_code', 'fr')->firstOrFail();
        $this->assertSame('error', $connection->status);
        $this->assertStringContainsString('chaine attendue', strtolower((string) $connection->last_error));
    }

    public function test_refresh_updates_token_and_marks_connected(): void
    {
        $connection = ChannelConnection::create([
            'channel_code' => 'fr',
            'google_project_id' => 'proj-fr',
            'youtube_channel_id' => 'UC_FR_REAL',
            'status' => 'expired',
            'token_expires_at' => now()->subHour(),
        ]);
        $connection->setClientId('client-fr');
        $connection->setClientSecret('secret-fr');
        $connection->setRefreshToken('refresh-fr');
        $connection->save();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response([
                'access_token' => 'new-access',
                'expires_in' => 3600,
            ], 200),
        ]);

        $token = app(GoogleOAuthClient::class)->refresh($connection);

        $this->assertSame('new-access', $token);
        $connection->refresh();
        $this->assertSame('connected', $connection->status);
        $this->assertNull($connection->last_error);
        $this->assertSame('new-access', $connection->getAccessToken());
    }

    public function test_refresh_failure_marks_expired_without_deleting_history(): void
    {
        $connection = ChannelConnection::create([
            'channel_code' => 'fr',
            'google_project_id' => 'proj-fr',
            'youtube_channel_id' => 'UC_FR_REAL',
            'status' => 'connected',
            'token_expires_at' => now()->subHour(),
        ]);
        $connection->setRefreshToken('refresh-fr');
        $connection->save();

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400),
        ]);

        try {
            app(GoogleOAuthClient::class)->validAccessToken($connection);
            $this->fail('Exception attendue.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('reautorisation', strtolower($e->getMessage()));
        }

        $connection->refresh();
        $this->assertSame('expired', $connection->status);
        $this->assertNotNull($connection->last_error);
    }

    public function test_revoke_clears_tokens_and_keeps_record(): void
    {
        $connection = ChannelConnection::create([
            'channel_code' => 'ar',
            'google_project_id' => 'proj-ar',
            'youtube_channel_id' => 'UC_AR_REAL',
            'status' => 'connected',
        ]);
        $connection->setAccessToken('access-ar');
        $connection->setRefreshToken('refresh-ar');
        $connection->save();

        Http::fake(['oauth2.googleapis.com/revoke' => Http::response('', 200)]);

        app(GoogleOAuthClient::class)->revoke($connection);

        $connection->refresh();
        $this->assertSame('disabled', $connection->status);
        $this->assertNull($connection->getAccessToken());
        $this->assertNull($connection->getRefreshToken());
        $this->assertDatabaseHas('l6_channel_connections', ['channel_code' => 'ar']);
        $this->assertGreaterThan(0, ApiEvent::where('scope', 'oauth.ar')->where('event', 'revoked')->count());
    }
}
