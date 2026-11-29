<?php

namespace App\Http\Controllers;

use App\Models\ApiEvent;
use App\Models\ChannelConnection;
use App\Models\QuotaUsage;
use App\Services\Google\GoogleOAuthClient;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Throwable;

/** Connexions Google x2 (dashboard), OAuth callback, diagnostics. */
class ConnectionsController extends Controller
{
    public function index()
    {
        $connections = ChannelConnection::all()->keyBy('channel_code');
        $quotas = QuotaUsage::where('usage_date', now()->toDateString())->get();

        return view('l6.pages.connections', [
            'connections' => $connections,
            'quotaRows' => $quotas,
            'apiEvents' => ApiEvent::orderByDesc('id')->limit(60)->get(),
        ]);
    }

    public function authorizeChannel(string $channelCode, GoogleOAuthClient $oauth)
    {
        try {
            $url = $oauth->authorizeUrl($channelCode);
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        return redirect()->away($url);
    }

    public function callback(string $channelCode, Request $request, GoogleOAuthClient $oauth)
    {
        try {
            $connection = $oauth->handleCallback(
                $channelCode,
                $request->query('code'),
                $request->query('state')
            );
        } catch (Throwable $e) {
            return redirect()->route('l6.connections')->with('error', 'Autorisation '.$channelCode.' refusée : '.$e->getMessage());
        }

        return redirect()->route('l6.connections')->with(
            'status',
            sprintf('Chaîne %s autorisée (projet Analytics %s, tokens chiffrés).', strtoupper($channelCode), $connection->google_project_id)
        );
    }

    public function disconnect(string $channelCode, GoogleOAuthClient $oauth)
    {
        $connection = ChannelConnection::where('channel_code', $channelCode)->firstOrFail();
        $oauth->revoke($connection);
        return back()->with('status', 'Connexion '.strtoupper($channelCode).' révoquée proprement (historique conservé).');
    }
}
