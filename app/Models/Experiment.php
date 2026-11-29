<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Experience A/B (baseline vs variante, echantillon minimal, conclusion honnete). */
class Experiment extends Model
{
    protected $table = 'l6_experiments';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'results' => 'array'];
    }
}
