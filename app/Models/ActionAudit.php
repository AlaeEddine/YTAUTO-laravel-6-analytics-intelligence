<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Trace immuable des decisions de la boucle d'amelioration continue (L6 uniquement). */
class ActionAudit extends Model
{
    protected $table = 'l6_action_audits';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
