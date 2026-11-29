<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Connexion Google Analytics d'une chaine (fr|ar) : DEUX projets Google
 * distincts, separes des projets d'upload L4. Credentials et tokens chiffres.
 */
class ChannelConnection extends Model
{
    protected $table = 'l6_channel_connections';

    protected $guarded = [];

    protected $hidden = ['client_id', 'client_secret', 'access_token', 'refresh_token'];

    protected function casts(): array
    {
        return [
            'token_expires_at' => 'datetime',
            'authorized_at' => 'datetime',
            'last_sync_at' => 'datetime',
            'scopes_granted' => 'array',
        ];
    }

    public function isConnected(): bool
    {
        return $this->status === 'connected';
    }

    public function setClientId(?string $v): void { $this->client_id = $v === null ? null : encrypt($v); }
    public function getClientId(): ?string { return $this->client_id ? $this->safeDecrypt($this->client_id) : null; }
    public function setClientSecret(?string $v): void { $this->client_secret = $v === null ? null : encrypt($v); }
    public function getClientSecret(): ?string { return $this->client_secret ? $this->safeDecrypt($this->client_secret) : null; }
    public function setAccessToken(?string $v): void { $this->access_token = $v === null ? null : encrypt($v); }
    public function getAccessToken(): ?string { return $this->access_token ? $this->safeDecrypt($this->access_token) : null; }
    public function setRefreshToken(?string $v): void { $this->refresh_token = $v === null ? null : encrypt($v); }
    public function getRefreshToken(): ?string { return $this->refresh_token ? $this->safeDecrypt($this->refresh_token) : null; }

    private function safeDecrypt(string $cipher): ?string
    {
        try { return decrypt($cipher); } catch (\Throwable) { return null; }
    }
}
