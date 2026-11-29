<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Utilisateur local L6 (table l6_users). Identique aux comptes des autres
 * couches : application autonome, authentification propre.
 */
class L6User extends Authenticatable
{
    use Notifiable;

    protected $table = 'l6_users';

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
