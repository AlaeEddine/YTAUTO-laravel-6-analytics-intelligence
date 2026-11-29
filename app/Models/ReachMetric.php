<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Portee des miniatures par video/jour (impressions + CTR des rapports reach). */
class ReachMetric extends Model
{
    protected $table = 'l6_reach_metrics';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['captured_on' => 'date'];
    }
}
