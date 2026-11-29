<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Etat cle/valeur L6 (curseurs de synchronisation). */
class StateEntry extends Model
{
    protected $table = 'l6_state';

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['updated_at' => 'datetime'];
    }
}
