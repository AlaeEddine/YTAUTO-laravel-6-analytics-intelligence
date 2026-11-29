<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Compteur de quota par projet Analytics (chaine x API x jour). */
class QuotaUsage extends Model
{
    protected $table = 'l6_quota_usage';

    protected $guarded = [];

    /*
     * La colonne est un DATE : on conserve la forme 'Y-m-d' sans cast Eloquent.
     * Un cast 'date' ecrivait 'Y-m-d 00:00:00' et rendait le where/updateOrCreate
     * incapable de retrouver la ligne du jour (doublon de quota).
     */
}
