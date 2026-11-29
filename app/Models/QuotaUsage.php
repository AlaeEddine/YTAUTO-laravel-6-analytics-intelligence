<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Compteur de quota par projet Analytics (chaine x API x jour). */
class QuotaUsage extends Model
{
    protected $table = 'l6_quota_usage';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['usage_date' => 'date'];
    }
}
